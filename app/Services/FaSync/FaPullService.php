<?php

namespace App\Services\FaSync;

use App\Models\FaSyncAnomaly;
use App\Models\FaSyncRun;
use App\Models\Part;
use App\Models\PartStatusLog;
use App\Models\PartUnit;
use App\Models\Product;
use App\Services\PartQueryService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class FaPullService
{
    private const CHUNK_SIZE = 500;

    public function __construct(
        private readonly FaP9Reader $reader,
        private readonly P9SnapshotAssembler $assembler,
        private readonly PartQueryService $partQuery
    ) {
    }

    /**
     * Jalankan sinkronisasi FA (delta atau full) untuk produk fa_pull.
     *
     * @return array{ok: bool, status: string, message: string, run?: FaSyncRun}
     */
    public function pull(
        Product $product,
        string $mode = 'delta',
        string $triggerType = 'cron',
        bool $isInitial = false
    ): array {
        if (!config('gudang.fa_pull_enabled')) {
            return [
                'ok' => false,
                'status' => 'disabled',
                'message' => 'Sinkronisasi FA sedang dinonaktifkan (FA_PULL_ENABLED=false).',
            ];
        }

        if (!$product->isFaPull() || empty($product->fa_connection)) {
            return [
                'ok' => false,
                'status' => 'invalid_product',
                'message' => "Produk {$product->code} tidak menggunakan mode fa_pull.",
            ];
        }

        $cooldownSeconds = max(0, (int) config('gudang.manual_cooldown_seconds', 90));
        $cooldownKey = "fa_pull_manual_cooldown_{$product->code}";

        if ($triggerType === 'manual' && $cooldownSeconds > 0 && Cache::store('file')->has($cooldownKey)) {
            $retryAt = Cache::store('file')->get($cooldownKey);
            $remaining = max(1, (int) now()->diffInSeconds(Carbon::parse($retryAt), false));

            return [
                'ok' => false,
                'status' => 'cooldown',
                'message' => "Tunggu {$remaining} detik sebelum memperbarui data lagi.",
            ];
        }

        $lock = Cache::store('file')->lock("fa_pull_lock_{$product->code}", 60);
        if (!$lock->get()) {
            return [
                'ok' => false,
                'status' => 'locked',
                'message' => 'Sinkronisasi sedang berjalan di latar belakang.',
            ];
        }

        $startedAt = now();
        $startedMicro = microtime(true);

        try {
            $lastSuccessWatermark = FaSyncRun::query()
                ->where('product_id', $product->id)
                ->where('status', 'success')
                ->whereNotNull('watermark_at')
                ->latest('id')
                ->value('watermark_at');

            $watermarkCarbon = $lastSuccessWatermark ? Carbon::parse($lastSuccessWatermark) : null;

            $raw = $this->reader->fetchSnapshot($product->fa_connection, $mode, $watermarkCarbon);
            $assembled = $this->assembler->assemble($raw);

            $rowsRead = count($raw['master_stocks']);
            $incomingUnits = $assembled['units'];
            $anomalies = $assembled['anomalies'];

            $result = $this->applyToLocalDatabase(
                $product,
                $incomingUnits,
                $anomalies,
                $isInitial
            );

            $finishedAt = now();
            $durationMs = (int) round((microtime(true) - $startedMicro) * 1000);

            if ($result['aborted_threshold']) {
                $run = FaSyncRun::create([
                    'product_id' => $product->id,
                    'mode' => $mode,
                    'trigger_type' => $triggerType,
                    'started_at' => $startedAt,
                    'finished_at' => $finishedAt,
                    'duration_ms' => $durationMs,
                    'rows_read' => $rowsRead,
                    'rows_created' => 0,
                    'rows_updated' => 0,
                    'anomalies_count' => count($anomalies),
                    'status' => 'aborted_threshold',
                    'message' => $result['message'],
                    'watermark_at' => $watermarkCarbon,
                ]);

                return [
                    'ok' => false,
                    'status' => 'aborted_threshold',
                    'message' => $result['message'],
                    'run' => $run,
                ];
            }

            $run = FaSyncRun::create([
                'product_id' => $product->id,
                'mode' => $mode,
                'trigger_type' => $triggerType,
                'started_at' => $startedAt,
                'finished_at' => $finishedAt,
                'duration_ms' => $durationMs,
                'rows_read' => $rowsRead,
                'rows_created' => $result['created'],
                'rows_updated' => $result['updated'],
                'anomalies_count' => count($anomalies),
                'status' => 'success',
                'message' => "Sinkronisasi {$mode} selesai ({$result['created']} baru, {$result['updated']} diperbarui).",
                'watermark_at' => $startedAt,
            ]);

            if ($triggerType === 'manual' && $cooldownSeconds > 0) {
                Cache::store('file')->put($cooldownKey, now()->addSeconds($cooldownSeconds)->toIso8601String(), $cooldownSeconds);
            }

            $this->partQuery->clearKpiCache();

            return [
                'ok' => true,
                'status' => 'success',
                'message' => $run->message,
                'run' => $run,
            ];
        } catch (Throwable $e) {
            $finishedAt = now();
            $durationMs = (int) round((microtime(true) - $startedMicro) * 1000);

            $run = FaSyncRun::create([
                'product_id' => $product->id,
                'mode' => $mode,
                'trigger_type' => $triggerType,
                'started_at' => $startedAt,
                'finished_at' => $finishedAt,
                'duration_ms' => $durationMs,
                'rows_read' => 0,
                'rows_created' => 0,
                'rows_updated' => 0,
                'anomalies_count' => 0,
                'status' => 'failed',
                'message' => mb_substr($e->getMessage(), 0, 1000),
            ]);

            return [
                'ok' => false,
                'status' => 'failed',
                'message' => 'Gagal terhubung ke database FA: ' . $e->getMessage(),
                'run' => $run,
            ];
        } finally {
            $lock->release();
        }
    }

    /**
     * @param array<int, array<string, mixed>> $incomingUnits
     * @param array<int, array<string, mixed>> $anomalies
     * @return array{aborted_threshold: bool, created: int, updated: int, message: string}
     */
    private function applyToLocalDatabase(
        Product $product,
        array $incomingUnits,
        array $anomalies,
        bool $isInitial
    ): array {
        $aborted = false;
        $abortMessage = '';
        $created = 0;
        $updated = 0;

        DB::transaction(function () use (
            $product,
            $incomingUnits,
            $anomalies,
            $isInitial,
            &$aborted,
            &$abortMessage,
            &$created,
            &$updated
        ) {
            $partsByCode = Part::where('product_id', $product->id)->get()->keyBy('code');

            // Pastikan part_code dari FA tersedia di katalog produk
            foreach ($incomingUnits as $u) {
                $code = $u['part_code'];
                if (!$partsByCode->has($code)) {
                    $newPart = Part::create([
                        'product_id' => $product->id,
                        'code' => $code,
                        'name' => "Part {$code}",
                        'role' => Part::ROLE_MAIN,
                        'is_composite' => false,
                    ]);
                    $partsByCode->put($code, $newPart);
                }
            }

            $existingCount = PartUnit::where('product_id', $product->id)->count();
            $existingMap = [];

            foreach (array_chunk($incomingUnits, self::CHUNK_SIZE) as $chunk) {
                $sns = array_values(array_unique(array_column($chunk, 'sn')));
                $fetched = PartUnit::where('product_id', $product->id)
                    ->whereIn('sn', $sns)
                    ->get();

                foreach ($fetched as $ex) {
                    $existingMap["{$ex->part_id}|{$ex->sn}"] = $ex;
                }
            }

            $toInsert = [];
            $toUpdate = [];
            $pendingLogs = [];
            $now = now();
            $nowStr = $now->toDateTimeString();

            foreach ($incomingUnits as $u) {
                $part = $partsByCode->get($u['part_code']);
                $key = "{$part->id}|{$u['sn']}";
                $existing = $existingMap[$key] ?? null;

                $tahapVal = $u['tahap']->value;
                $penandaVal = $u['penanda']?->value;
                $occurredStr = $u['occurred_at']->toDateTimeString();

                if ($existing === null) {
                    $toInsert[] = [
                        'product_id' => $product->id,
                        'part_id' => $part->id,
                        'sn' => $u['sn'],
                        'maker_id' => null,
                        'set_code' => $u['set_code'],
                        'wo_number' => $u['wo_number'],
                        'tahap' => $tahapVal,
                        'penanda' => $penandaVal,
                        'fa_master_id' => $u['fa_master_id'],
                        'last_event_at' => $occurredStr,
                        'created_at' => $nowStr,
                        'updated_at' => $nowStr,
                        '_log' => [
                            'tahap' => $tahapVal,
                            'penanda' => $penandaVal,
                            'set_code' => $u['set_code'],
                            'wo_number' => $u['wo_number'],
                            'occurred_at' => $occurredStr,
                            'source' => 'fa_pull',
                            'source_state' => json_encode($u['source_state']),
                        ],
                    ];
                } else {
                    $stateChanged = $existing->tahap?->value !== $tahapVal
                        || $existing->penanda?->value !== $penandaVal
                        || $existing->set_code !== $u['set_code']
                        || $existing->wo_number !== $u['wo_number'];

                    $metaChanged = $stateChanged || $existing->fa_master_id !== $u['fa_master_id'];

                    if ($metaChanged) {
                        $toUpdate[] = [
                            'model' => $existing,
                            'data' => [
                                'set_code' => $u['set_code'],
                                'wo_number' => $u['wo_number'],
                                'tahap' => $tahapVal,
                                'penanda' => $penandaVal,
                                'fa_master_id' => $u['fa_master_id'],
                                'last_event_at' => $occurredStr,
                            ],
                            'log' => $stateChanged ? [
                                'part_unit_id' => $existing->id,
                                'tahap' => $tahapVal,
                                'penanda' => $penandaVal,
                                'set_code' => $u['set_code'],
                                'wo_number' => $u['wo_number'],
                                'occurred_at' => $occurredStr,
                                'source' => 'fa_pull',
                                'source_state' => json_encode($u['source_state']),
                                'created_at' => $nowStr,
                                'updated_at' => $nowStr,
                            ] : null,
                        ];
                    }
                }
            }

            // Mass-Reset Circuit Breaker (non-initial runs)
            $totalChanged = count($toInsert) + count($toUpdate);
            $maxCount = (int) config('gudang.max_change_count', 500);
            $maxPercent = (float) config('gudang.max_change_percent', 10);

            if (!$isInitial && $existingCount > 0) {
                $percent = ($totalChanged / $existingCount) * 100;
                if ($totalChanged > $maxCount || $percent > $maxPercent) {
                    $aborted = true;
                    $abortMessage = sprintf(
                        'Circuit breaker aktif: %d unit berubah (%.1f%% dari %d total unit). Transaksi dibatalkan.',
                        $totalChanged,
                        $percent,
                        $existingCount
                    );

                    return;
                }
            }

            // Insert baru
            foreach (array_chunk($toInsert, self::CHUNK_SIZE) as $insertChunk) {
                $insertRows = [];
                foreach ($insertChunk as $row) {
                    $logData = $row['_log'];
                    unset($row['_log']);
                    $insertRows[] = $row;
                    $pendingLogs["{$row['part_id']}|{$row['sn']}"] = $logData;
                }

                PartUnit::insert($insertRows);
                $created += count($insertRows);

                $insertedUnits = PartUnit::where('product_id', $product->id)
                    ->whereIn('sn', array_column($insertRows, 'sn'))
                    ->get(['id', 'part_id', 'sn']);

                $logBatch = [];
                foreach ($insertedUnits as $iu) {
                    $l = $pendingLogs["{$iu->part_id}|{$iu->sn}"] ?? null;
                    if ($l !== null) {
                        $l['part_unit_id'] = $iu->id;
                        $l['created_at'] = $nowStr;
                        $l['updated_at'] = $nowStr;
                        $logBatch[] = $l;
                    }
                }
                if (!empty($logBatch)) {
                    PartStatusLog::insert($logBatch);
                }
            }

            // Update eksisting (tidak menyentuh maker_id!)
            $updateLogs = [];
            foreach ($toUpdate as $item) {
                $item['model']->update($item['data']);
                $updated++;
                if ($item['log'] !== null) {
                    $updateLogs[] = $item['log'];
                }
            }
            foreach (array_chunk($updateLogs, self::CHUNK_SIZE) as $logChunk) {
                PartStatusLog::insert($logChunk);
            }

            // Catat anomali per baris
            foreach ($anomalies as $anomaly) {
                FaSyncAnomaly::create([
                    'product_id' => $product->id,
                    'sn' => $anomaly['sn'],
                    'part_type' => $anomaly['part_type'],
                    'reason' => $anomaly['reason'],
                    'source_state' => $anomaly['source_state'],
                ]);
            }
        });

        return [
            'aborted_threshold' => $aborted,
            'created' => $created,
            'updated' => $updated,
            'message' => $abortMessage,
        ];
    }
}
