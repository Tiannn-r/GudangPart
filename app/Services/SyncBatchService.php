<?php

namespace App\Services;

use App\Models\Part;
use App\Models\PartStatusLog;
use App\Models\PartUnit;
use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class SyncBatchService
{
    /**
     * Proses maksimal 150 event dari Outbox Final Assy secara idempoten.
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

        $partIdsByCode = Part::pluck('id', 'part_code')->all();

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
                    $serialNumber = trim((string) ($event['serial_number'] ?? ''));
                    $newStatus = trim((string) ($event['status'] ?? ''));
                    $setCode = $this->normalizeSetCode($event['set_code'] ?? null);
                    $occurredAtRaw = (string) ($event['occurred_at'] ?? '');

                    if ($partCode === '' || $serialNumber === '' || $newStatus === '' || $occurredAtRaw === '') {
                        throw new InvalidArgumentException('Field part_code, serial_number, status, dan occurred_at wajib diisi.');
                    }

                    if (!isset($partIdsByCode[$partCode])) {
                        throw new InvalidArgumentException("Part dengan part_code '{$partCode}' tidak ditemukan.");
                    }

                    $partId = (int) $partIdsByCode[$partCode];
                    $occurredAt = Carbon::parse($occurredAtRaw);

                    $unit = PartUnit::where('part_id', $partId)
                        ->where('serial_number', $serialNumber)
                        ->lockForUpdate()
                        ->first();

                    if ($unit === null) {
                        $unit = PartUnit::create([
                            'part_id' => $partId,
                            'serial_number' => $serialNumber,
                            'maker_id' => null,
                            'allocated_product_id' => $product->id,
                            'status' => $newStatus,
                            'set_code' => $setCode,
                            'last_event_at' => $occurredAt,
                        ]);

                        $oldStatus = null;
                        $loggedStatus = $newStatus;
                        $loggedSetCode = $setCode;
                    } else {
                        $oldStatus = $unit->status;
                        $isFresh = $unit->last_event_at === null
                            || $occurredAt->greaterThanOrEqualTo($unit->last_event_at);

                        if ($isFresh) {
                            $unit->status = $newStatus;
                            $unit->set_code = $setCode;
                            if ($unit->allocated_product_id === null) {
                                $unit->allocated_product_id = $product->id;
                            }
                            $unit->last_event_at = $occurredAt;
                            $unit->save();

                            $loggedStatus = $newStatus;
                            $loggedSetCode = $setCode;
                        } else {
                            $loggedStatus = $unit->status;
                            $loggedSetCode = $unit->set_code;
                        }
                    }

                    PartStatusLog::create([
                        'event_uuid' => $uuid,
                        'part_unit_id' => $unit->id,
                        'old_status' => $oldStatus,
                        'new_status' => $loggedStatus,
                        'set_code' => $loggedSetCode,
                        'changed_at' => $occurredAt,
                    ]);
                });

                $processedUuids[] = $uuid;
                $seenInBatch[$uuid] = true;
            } catch (\Throwable $e) {
                $failed[] = [
                    'event_uuid' => $uuid,
                    'error' => Str::limit($e->getMessage(), 255, '...'),
                ];
            }
        }

        return [
            'processed_uuids' => $processedUuids,
            'duplicate_uuids' => $duplicateUuids,
            'failed' => $failed,
        ];
    }

    private function normalizeSetCode(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string) $value);

        return ($trimmed === '' || $trimmed === '-') ? null : $trimmed;
    }
}
