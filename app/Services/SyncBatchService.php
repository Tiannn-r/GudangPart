<?php

namespace App\Services;

use App\Enums\PartPenanda;
use App\Enums\PartTahap;
use App\Models\Part;
use App\Models\PartStatusLog;
use App\Models\PartUnit;
use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SyncBatchService
{
    public function __construct(
        private readonly PartQueryService $partQuery
    ) {
    }

    /**
     * Proses maksimal 150 event untuk produk manual_api secara idempoten.
     *
     * @param array<int, array<string, mixed>> $events
     * @return array{
     *     processed_uuids: array<int, string>,
     *     duplicate_uuids: array<int, string>,
     *     failed: array<int, array{event_uuid: string, error: string}>
     * }
     */
    public function syncBatch(Product $product, array $events): array
    {
        $allUuids = array_values(array_filter(array_map(
            fn ($ev) => is_array($ev) ? trim((string) ($ev['event_uuid'] ?? '')) : '',
            $events
        )));

        $existingUuids = empty($allUuids)
            ? []
            : PartStatusLog::whereIn('event_uuid', $allUuids)
                ->pluck('event_uuid')
                ->flip()
                ->all();

        $partIdsByCode = Part::where('product_id', $product->id)
            ->pluck('id', 'code')
            ->all();

        $processedUuids = [];
        $duplicateUuids = [];
        $failed = [];
        $seenInBatch = [];

        foreach ($events as $event) {
            $uuid = trim((string) ($event['event_uuid'] ?? ''));

            if ($uuid === '') {
                $failed[] = [
                    'event_uuid' => '',
                    'error' => 'event_uuid wajib diisi.',
                ];
                continue;
            }

            if (isset($existingUuids[$uuid]) || isset($seenInBatch[$uuid])) {
                $duplicateUuids[] = $uuid;
                continue;
            }

            try {
                DB::transaction(function () use ($product, $uuid, $event, $partIdsByCode) {
                    $partCode = trim((string) ($event['part_code'] ?? ''));
                    $sn = strtoupper(trim((string) ($event['sn'] ?? $event['serial_number'] ?? '')));
                    $rawTahap = trim((string) ($event['tahap'] ?? $event['status'] ?? ''));
                    $rawPenanda = trim((string) ($event['penanda'] ?? ''));
                    $setCode = $this->normalizeNullable($event['set_code'] ?? null);
                    $woNumber = $this->normalizeNullable($event['wo_number'] ?? null);
                    $occurredAtRaw = (string) ($event['occurred_at'] ?? '');

                    if ($partCode === '' || $sn === '' || $rawTahap === '' || $occurredAtRaw === '') {
                        throw new InvalidArgumentException('Field part_code, sn/serial_number, tahap, dan occurred_at wajib diisi.');
                    }

                    if (!isset($partIdsByCode[$partCode])) {
                        throw new InvalidArgumentException("Part '{$partCode}' tidak ditemukan pada produk {$product->code}.");
                    }

                    $tahap = PartTahap::tryFrom($rawTahap);
                    if ($tahap === null) {
                        throw new InvalidArgumentException("Tahap '{$rawTahap}' tidak valid.");
                    }

                    $penanda = null;
                    if ($rawPenanda !== '') {
                        $penanda = PartPenanda::tryFrom($rawPenanda);
                        if ($penanda === null) {
                            throw new InvalidArgumentException("Penanda '{$rawPenanda}' tidak valid.");
                        }
                    }

                    $partId = (int) $partIdsByCode[$partCode];
                    $occurredAt = Carbon::parse($occurredAtRaw);

                    $unit = PartUnit::where('product_id', $product->id)
                        ->where('part_id', $partId)
                        ->where('sn', $sn)
                        ->lockForUpdate()
                        ->first();

                    if ($unit === null) {
                        $unit = PartUnit::create([
                            'product_id' => $product->id,
                            'part_id' => $partId,
                            'sn' => $sn,
                            'maker_id' => null,
                            'set_code' => $setCode,
                            'wo_number' => $woNumber,
                            'tahap' => $tahap,
                            'penanda' => $penanda,
                            'last_event_at' => $occurredAt,
                        ]);
                    } elseif ($unit->last_event_at === null || $occurredAt->greaterThanOrEqualTo($unit->last_event_at)) {
                        $unit->update([
                            'tahap' => $tahap,
                            'penanda' => $penanda,
                            'set_code' => $setCode,
                            'wo_number' => $woNumber,
                            'last_event_at' => $occurredAt,
                        ]);
                    }

                    PartStatusLog::create([
                        'part_unit_id' => $unit->id,
                        'tahap' => $tahap,
                        'penanda' => $penanda,
                        'set_code' => $setCode,
                        'wo_number' => $woNumber,
                        'occurred_at' => $occurredAt,
                        'source' => 'api',
                        'source_state' => $event,
                        'event_uuid' => $uuid,
                    ]);
                });

                $seenInBatch[$uuid] = true;
                $processedUuids[] = $uuid;
            } catch (\Throwable $e) {
                $failed[] = [
                    'event_uuid' => $uuid,
                    'error' => $e->getMessage(),
                ];
            }
        }

        if (!empty($processedUuids)) {
            $this->partQuery->clearKpiCache();
        }

        return [
            'processed_uuids' => $processedUuids,
            'duplicate_uuids' => $duplicateUuids,
            'failed' => $failed,
        ];
    }

    private function normalizeNullable(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
