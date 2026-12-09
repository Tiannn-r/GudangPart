<?php

namespace App\Services\FaSync;

use Carbon\CarbonInterface;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

class FaP9Reader
{
    private const OVERLAP_MINUTES = 2;

    /**
     * Baca raw rows dari 5 flat VIEW FA secara chunked (LIMIT 500 + sleep pacing).
     *
     * @return array{
     *     master_stocks: array<int, object>,
     *     trays: array<int, object>,
     *     assemblies: array<int, object>,
     *     do_items: array<int, object>,
     *     standalone_pl: array<int, object>
     * }
     */
    public function fetchSnapshot(string $connectionName, string $mode, ?CarbonInterface $lastWatermark): array
    {
        $conn = DB::connection($connectionName);
        $this->prepareSession($conn);

        $chunkSize = max(1, (int) config('gudang.chunk_size', 500));
        $sleepUs = max(0, (int) config('gudang.chunk_sleep_ms', 150)) * 1000;

        $isDelta = $mode === 'delta' && $lastWatermark !== null;
        $since = $isDelta ? $lastWatermark->copy()->subMinutes(self::OVERLAP_MINUTES)->toDateTimeString() : null;

        if ($isDelta) {
            $changedStocks = $this->readChunked($conn, 'v_gp_master_stocks', $chunkSize, $sleepUs, $since);
            $changedAssemblies = $this->readChunked($conn, 'v_gp_assemblies', $chunkSize, $sleepUs, $since);

            $trayIds = [];
            foreach ($changedStocks as $s) {
                if (!empty($s->allocated_tray_id)) {
                    $trayIds[(int) $s->allocated_tray_id] = (int) $s->allocated_tray_id;
                }
            }
            foreach ($changedAssemblies as $a) {
                if (!empty($a->tray_id)) {
                    $trayIds[(int) $a->tray_id] = (int) $a->tray_id;
                }
            }

            if (!empty($trayIds)) {
                $trayIdList = array_values($trayIds);
                $trayStocks = $this->readWhereIn($conn, 'v_gp_master_stocks', 'allocated_tray_id', $trayIdList, $chunkSize);
                $trayAssemblies = $this->readWhereIn($conn, 'v_gp_assemblies', 'tray_id', $trayIdList, $chunkSize);

                $masterStocks = $this->mergeById($changedStocks, $trayStocks);
                $assemblies = $this->mergeById($changedAssemblies, $trayAssemblies);
                $trays = $this->readWhereIn($conn, 'v_gp_trays', 'id', $trayIdList, $chunkSize);
            } else {
                $masterStocks = $changedStocks;
                $assemblies = $changedAssemblies;
                $trays = [];
            }
        } else {
            $masterStocks = $this->readChunked($conn, 'v_gp_master_stocks', $chunkSize, $sleepUs);
            $trays = $this->readChunked($conn, 'v_gp_trays', $chunkSize, $sleepUs);
            $assemblies = $this->readChunked($conn, 'v_gp_assemblies', $chunkSize, $sleepUs);
        }

        // DO items & standalone PL selalu diperlukan untuk resolve status Dikirim
        $doItems = $this->readChunked($conn, 'v_gp_do_items', $chunkSize, $sleepUs);
        $standalonePl = $this->readChunked($conn, 'v_gp_standalone_pl_active', $chunkSize, $sleepUs);

        return [
            'master_stocks' => $masterStocks,
            'trays' => $trays,
            'assemblies' => $assemblies,
            'do_items' => $doItems,
            'standalone_pl' => $standalonePl,
        ];
    }

    private function prepareSession(ConnectionInterface $conn): void
    {
        $driver = $conn->getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $timeout = max(1, (int) config('gudang.query_timeout', 5));
            $conn->statement("SET SESSION max_statement_time = {$timeout}");
        }
    }

    /**
     * @return array<int, object>
     */
    private function readChunked(
        ConnectionInterface $conn,
        string $view,
        int $chunkSize,
        int $sleepUs,
        ?string $since = null
    ): array {
        $rows = [];
        $lastId = 0;

        while (true) {
            $query = $conn->table($view)
                ->where('id', '>', $lastId)
                ->orderBy('id', 'asc')
                ->limit($chunkSize);

            if ($since !== null) {
                $query->where(function ($q) use ($since) {
                    $q->where('updated_at', '>=', $since)
                        ->orWhere('created_at', '>=', $since);
                });
            }

            $batch = $query->get()->all();
            if (empty($batch)) {
                break;
            }

            foreach ($batch as $row) {
                $rows[] = $row;
                $lastId = max($lastId, (int) $row->id);
            }

            if (count($batch) < $chunkSize) {
                break;
            }

            if ($sleepUs > 0) {
                usleep($sleepUs);
            }
        }

        return $rows;
    }

    /**
     * @param array<int, int> $ids
     * @return array<int, object>
     */
    private function readWhereIn(
        ConnectionInterface $conn,
        string $view,
        string $column,
        array $ids,
        int $chunkSize
    ): array {
        $rows = [];
        foreach (array_chunk($ids, $chunkSize) as $idChunk) {
            $batch = $conn->table($view)
                ->whereIn($column, $idChunk)
                ->orderBy('id', 'asc')
                ->get()
                ->all();

            foreach ($batch as $row) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /**
     * @param array<int, object> $primary
     * @param array<int, object> $secondary
     * @return array<int, object>
     */
    private function mergeById(array $primary, array $secondary): array
    {
        $byId = [];
        foreach ($primary as $row) {
            $byId[(int) $row->id] = $row;
        }
        foreach ($secondary as $row) {
            $byId[(int) $row->id] = $row;
        }

        ksort($byId);

        return array_values($byId);
    }
}
