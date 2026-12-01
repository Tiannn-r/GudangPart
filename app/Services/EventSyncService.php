<?php

namespace App\Services;

use App\Models\AssembledSet;
use App\Models\AssembledSetPart;
use App\Models\Part;
use App\Models\PartStatusLog;
use App\Models\PartUnit;
use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class EventSyncService
{
    /**
     * Proses batch maksimal 150 event dari Outbox Final Assy secara idempoten.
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
                $type = (string) ($event['event_type'] ?? '');
                $occurredAt = Carbon::parse((string) ($event['occurred_at'] ?? 'now'));
                $payload = is_array($event['payload'] ?? null) ? $event['payload'] : [];

                DB::transaction(function () use ($product, $uuid, $type, $occurredAt, $payload, $partIdsByCode) {
                    match ($type) {
                        'part_status' => $this->handlePartStatus($product, $uuid, $occurredAt, $payload, $partIdsByCode),
                        'set_assembled' => $this->handleSetAssembled($product, $uuid, $occurredAt, $payload, $partIdsByCode),
                        'part_replaced' => $this->handlePartReplaced($product, $uuid, $occurredAt, $payload, $partIdsByCode),
                        default => throw new InvalidArgumentException("Tipe event tidak dikenal: {$type}"),
                    };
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

    /**
     * @param array<string, mixed> $payload
     * @param array<string, int> $partIdsByCode
     */
    private function handlePartStatus(
        Product $product,
        string $uuid,
        Carbon $occurredAt,
        array $payload,
        array $partIdsByCode
    ): void {
        $partCode = trim((string) ($payload['part_code'] ?? ''));
        $serialNumber = trim((string) ($payload['serial_number'] ?? ''));
        $newStatus = trim((string) ($payload['status'] ?? ''));

        if ($partCode === '' || $serialNumber === '' || $newStatus === '') {
            throw new InvalidArgumentException('Payload part_status wajib memiliki part_code, serial_number, dan status.');
        }

        $partId = $this->resolvePartId($partCode, $partIdsByCode);
        $unit = $this->lockOrCreatePartUnit($partId, $serialNumber, $product->id, $newStatus, $occurredAt, $payload);

        $oldStatus = $unit->status;
        $isFresh = $unit->wasRecentlyCreated
            || $unit->last_event_at === null
            || $occurredAt->greaterThanOrEqualTo($unit->last_event_at);

        if (!$unit->wasRecentlyCreated && $isFresh) {
            $unit->status = $newStatus;
            if (array_key_exists('is_replaced_from_assy', $payload)) {
                $unit->is_replaced_from_assy = (bool) $payload['is_replaced_from_assy'];
            }
            if (array_key_exists('reason', $payload)) {
                $unit->last_reason = $payload['reason'];
            }

            if ($newStatus === PartUnit::STATUS_TERSEDIA && empty($payload['allocated_tray_id'])) {
                if ((int) $unit->allocated_product_id === (int) $product->id) {
                    $unit->allocated_product_id = null;
                }
            } elseif ($unit->allocated_product_id === null) {
                $unit->allocated_product_id = $product->id;
            }

            $unit->last_event_at = $occurredAt;
            $unit->save();
        }

        PartStatusLog::create([
            'event_uuid' => $uuid,
            'event_type' => 'part_status',
            'product_id' => $product->id,
            'part_unit_id' => $unit->id,
            'old_status' => $unit->wasRecentlyCreated ? null : $oldStatus,
            'new_status' => $isFresh ? $newStatus : $unit->status,
            'changed_at' => $occurredAt,
            'meta' => [
                'part_code' => $partCode,
                'serial_number' => $serialNumber,
                'reason' => $payload['reason'] ?? null,
                'stale_skipped' => !$isFresh,
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, int> $partIdsByCode
     */
    private function handleSetAssembled(
        Product $product,
        string $uuid,
        Carbon $occurredAt,
        array $payload,
        array $partIdsByCode
    ): void {
        $externalAssemblyId = (int) ($payload['external_assembly_id'] ?? 0);
        if ($externalAssemblyId <= 0) {
            throw new InvalidArgumentException('Payload set_assembled wajib memiliki external_assembly_id valid.');
        }

        $set = AssembledSet::where('product_id', $product->id)
            ->where('external_assembly_id', $externalAssemblyId)
            ->lockForUpdate()
            ->first();

        $oldStatus = $set?->assy_status;
        $isFresh = $set === null
            || $set->last_event_at === null
            || $occurredAt->greaterThanOrEqualTo($set->last_event_at);

        $assyStatus = $payload['status'] ?? $payload['assy_status'] ?? null;
        $tf1Status = $payload['assy_test_status'] ?? $payload['tf1_status'] ?? null;
        $qcStatus = $payload['qc_status'] ?? null;
        $whStatus = $payload['warehouse_receipt_status'] ?? $payload['wh_status'] ?? null;
        $doNumber = $payload['do_number'] ?? null;
        $primarySn = $this->normalizeOptionalString($payload['primary_sn'] ?? null);
        $trayCode = $this->normalizeOptionalString($payload['tray_code'] ?? null);
        $setNumber = isset($payload['set_number']) ? (int) $payload['set_number'] : null;
        $assembledAtRaw = $payload['finished_at'] ?? $payload['assembled_at'] ?? $payload['started_at'] ?? null;
        $assembledAt = $assembledAtRaw ? Carbon::parse((string) $assembledAtRaw) : $occurredAt;

        if ($set === null) {
            $set = AssembledSet::create([
                'product_id' => $product->id,
                'external_assembly_id' => $externalAssemblyId,
                'tray_code' => $trayCode,
                'set_number' => $setNumber,
                'primary_sn' => $primarySn,
                'assy_status' => $assyStatus,
                'tf1_status' => $tf1Status,
                'qc_status' => $qcStatus,
                'wh_status' => $whStatus,
                'do_number' => $doNumber,
                'assembled_at' => $assembledAt,
                'last_event_at' => $occurredAt,
            ]);
        } elseif ($isFresh) {
            $set->fill([
                'tray_code' => $trayCode ?? $set->tray_code,
                'set_number' => $setNumber ?? $set->set_number,
                'primary_sn' => $primarySn ?? $set->primary_sn,
                'assy_status' => $assyStatus,
                'tf1_status' => $tf1Status,
                'qc_status' => $qcStatus,
                'wh_status' => $whStatus,
                'do_number' => $doNumber,
                'assembled_at' => $set->assembled_at ?? $assembledAt,
                'last_event_at' => $occurredAt,
            ]);
            $set->save();
        }

        if ($isFresh && is_array($payload['parts'] ?? null)) {
            foreach ($payload['parts'] as $partItem) {
                if (!is_array($partItem)) {
                    continue;
                }
                $pCode = trim((string) ($partItem['part_code'] ?? ''));
                $sn = trim((string) ($partItem['serial_number'] ?? ''));
                if ($pCode === '' || $sn === '') {
                    continue;
                }

                $partId = $this->resolvePartId($pCode, $partIdsByCode);
                $unit = $this->lockOrCreatePartUnit(
                    $partId,
                    $sn,
                    $product->id,
                    PartUnit::STATUS_SUPPLIED,
                    $occurredAt,
                    []
                );

                if ($unit->allocated_product_id === null) {
                    $unit->allocated_product_id = $product->id;
                    $unit->save();
                }

                $alreadyActive = AssembledSetPart::where('assembled_set_id', $set->id)
                    ->where('part_unit_id', $unit->id)
                    ->where('link_status', AssembledSetPart::LINK_ACTIVE)
                    ->exists();

                if (!$alreadyActive) {
                    AssembledSetPart::create([
                        'assembled_set_id' => $set->id,
                        'part_unit_id' => $unit->id,
                        'link_status' => AssembledSetPart::LINK_ACTIVE,
                        'linked_at' => $occurredAt,
                    ]);
                }
            }
        }

        PartStatusLog::create([
            'event_uuid' => $uuid,
            'event_type' => 'set_assembled',
            'product_id' => $product->id,
            'assembled_set_id' => $set->id,
            'old_status' => $oldStatus,
            'new_status' => $isFresh ? ($assyStatus ?? $qcStatus ?? $whStatus) : $set->assy_status,
            'changed_at' => $occurredAt,
            'meta' => [
                'external_assembly_id' => $externalAssemblyId,
                'primary_sn' => $set->primary_sn,
                'qc_status' => $qcStatus,
                'wh_status' => $whStatus,
                'do_number' => $doNumber,
                'stale_skipped' => !$isFresh,
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, int> $partIdsByCode
     */
    private function handlePartReplaced(
        Product $product,
        string $uuid,
        Carbon $occurredAt,
        array $payload,
        array $partIdsByCode
    ): void {
        $externalAssemblyId = (int) ($payload['external_assembly_id'] ?? 0);
        $partCode = trim((string) ($payload['part_code'] ?? ''));
        $oldSn = trim((string) ($payload['old_serial_number'] ?? ''));
        $newSn = trim((string) ($payload['new_serial_number'] ?? ''));
        $oldNewStatus = trim((string) ($payload['old_new_status'] ?? PartUnit::STATUS_HOLD));
        $reason = $this->normalizeOptionalString($payload['reason'] ?? null);

        if ($externalAssemblyId <= 0 || $partCode === '' || $oldSn === '' || $newSn === '') {
            throw new InvalidArgumentException('Payload part_replaced tidak lengkap.');
        }

        $partId = $this->resolvePartId($partCode, $partIdsByCode);

        $set = AssembledSet::where('product_id', $product->id)
            ->where('external_assembly_id', $externalAssemblyId)
            ->lockForUpdate()
            ->first();

        if ($set === null) {
            $set = AssembledSet::create([
                'product_id' => $product->id,
                'external_assembly_id' => $externalAssemblyId,
                'primary_sn' => $partCode === '15' ? $newSn : null,
                'last_event_at' => $occurredAt,
            ]);
        }

        $oldUnit = $this->lockOrCreatePartUnit($partId, $oldSn, $product->id, $oldNewStatus, $occurredAt, [
            'is_replaced_from_assy' => $oldNewStatus !== PartUnit::STATUS_TERSEDIA,
            'reason' => $reason,
        ]);
        $oldUnitPrevStatus = $oldUnit->status;

        $isOldUnitFresh = $oldUnit->wasRecentlyCreated
            || $oldUnit->last_event_at === null
            || $occurredAt->greaterThanOrEqualTo($oldUnit->last_event_at);

        if (!$oldUnit->wasRecentlyCreated && $isOldUnitFresh) {
            $oldUnit->status = $oldNewStatus;
            $oldUnit->is_replaced_from_assy = $oldNewStatus !== PartUnit::STATUS_TERSEDIA;
            $oldUnit->last_reason = $reason ?? $oldUnit->last_reason;
            if ($oldNewStatus === PartUnit::STATUS_TERSEDIA && (int) $oldUnit->allocated_product_id === (int) $product->id) {
                $oldUnit->allocated_product_id = null;
            }
            $oldUnit->last_event_at = $occurredAt;
            $oldUnit->save();
        }

        // Ubah relasi part lama menjadi REPLACED (atau sisipkan catatan REPLACED jika belum tertaut)
        $activeOldLinks = AssembledSetPart::where('assembled_set_id', $set->id)
            ->where('part_unit_id', $oldUnit->id)
            ->where('link_status', AssembledSetPart::LINK_ACTIVE)
            ->get();

        if ($activeOldLinks->isNotEmpty()) {
            AssembledSetPart::where('assembled_set_id', $set->id)
                ->where('part_unit_id', $oldUnit->id)
                ->where('link_status', AssembledSetPart::LINK_ACTIVE)
                ->update([
                    'link_status' => AssembledSetPart::LINK_REPLACED,
                    'replaced_at' => $occurredAt,
                    'replace_reason' => $reason,
                    'updated_at' => now(),
                ]);
        } else {
            AssembledSetPart::create([
                'assembled_set_id' => $set->id,
                'part_unit_id' => $oldUnit->id,
                'link_status' => AssembledSetPart::LINK_REPLACED,
                'linked_at' => $set->assembled_at ?? $occurredAt,
                'replaced_at' => $occurredAt,
                'replace_reason' => $reason,
            ]);
        }

        // Pastikan part baru tertaut sebagai ACTIVE dan teralokasi ke produk ini
        $newUnit = $this->lockOrCreatePartUnit(
            $partId,
            $newSn,
            $product->id,
            PartUnit::STATUS_SUPPLIED,
            $occurredAt,
            []
        );

        $isNewUnitFresh = $newUnit->wasRecentlyCreated
            || $newUnit->last_event_at === null
            || $occurredAt->greaterThanOrEqualTo($newUnit->last_event_at);

        if (!$newUnit->wasRecentlyCreated && $isNewUnitFresh) {
            if ($newUnit->allocated_product_id === null) {
                $newUnit->allocated_product_id = $product->id;
            }
            if ($newUnit->status === PartUnit::STATUS_TERSEDIA) {
                $newUnit->status = PartUnit::STATUS_SUPPLIED;
            }
            $newUnit->last_event_at = $occurredAt;
            $newUnit->save();
        }

        $hasActiveNewLink = AssembledSetPart::where('assembled_set_id', $set->id)
            ->where('part_unit_id', $newUnit->id)
            ->where('link_status', AssembledSetPart::LINK_ACTIVE)
            ->exists();

        if (!$hasActiveNewLink) {
            AssembledSetPart::create([
                'assembled_set_id' => $set->id,
                'part_unit_id' => $newUnit->id,
                'link_status' => AssembledSetPart::LINK_ACTIVE,
                'linked_at' => $occurredAt,
            ]);
        }

        // Update primary_sn pada assembled_sets jika part utama yang diganti
        $isSetFresh = $set->last_event_at === null || $occurredAt->greaterThanOrEqualTo($set->last_event_at);
        if ($isSetFresh && ($partCode === '15' || $set->primary_sn === $oldSn || empty($set->primary_sn))) {
            $set->primary_sn = $newSn;
            $set->last_event_at = $occurredAt;
            $set->save();
        }

        PartStatusLog::create([
            'event_uuid' => $uuid,
            'event_type' => 'part_replaced',
            'product_id' => $product->id,
            'part_unit_id' => $oldUnit->id,
            'assembled_set_id' => $set->id,
            'old_status' => $oldUnit->wasRecentlyCreated ? null : $oldUnitPrevStatus,
            'new_status' => $isOldUnitFresh ? $oldNewStatus : $oldUnit->status,
            'changed_at' => $occurredAt,
            'meta' => [
                'part_code' => $partCode,
                'old_serial_number' => $oldSn,
                'new_serial_number' => $newSn,
                'new_part_unit_id' => $newUnit->id,
                'reason' => $reason,
            ],
        ]);
    }

    /**
     * @param array<string, int> $partIdsByCode
     */
    private function resolvePartId(string $partCode, array $partIdsByCode): int
    {
        if (isset($partIdsByCode[$partCode])) {
            return (int) $partIdsByCode[$partCode];
        }

        $partId = Part::where('part_code', $partCode)->value('id');
        if (!$partId) {
            throw new InvalidArgumentException("Part dengan part_code '{$partCode}' tidak ditemukan di katalog Gudang Part.");
        }

        return (int) $partId;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function lockOrCreatePartUnit(
        int $partId,
        string $serialNumber,
        int $productId,
        string $defaultStatus,
        Carbon $occurredAt,
        array $payload
    ): PartUnit {
        $unit = PartUnit::where('part_id', $partId)
            ->where('serial_number', $serialNumber)
            ->lockForUpdate()
            ->first();

        if ($unit !== null) {
            return $unit;
        }

        $shouldAssignProduct = !($defaultStatus === PartUnit::STATUS_TERSEDIA && empty($payload['allocated_tray_id']));

        return PartUnit::create([
            'part_id' => $partId,
            'serial_number' => $serialNumber,
            'allocated_product_id' => $shouldAssignProduct ? $productId : null,
            'status' => $defaultStatus,
            'is_replaced_from_assy' => (bool) ($payload['is_replaced_from_assy'] ?? false),
            'last_reason' => $payload['reason'] ?? null,
            'last_event_at' => $occurredAt,
        ]);
    }

    private function normalizeOptionalString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }
}
