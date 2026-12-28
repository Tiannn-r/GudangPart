<?php

namespace App\Services\FaSync;

use App\Enums\PartPenanda;
use App\Enums\PartTahap;
use App\Exceptions\UnmappableFaStateException;
use Carbon\Carbon;

class P9StageMapper
{
    private const RECOGNIZED_MASTER_STATUSES = [
        'TERSEDIA',
        'SUPPLIED',
        'PENDING VERIF ADMIN',
        'HOLD',
        'DECLINE',
        'DECLINED',
        'SCRAP',
        'REWORK',
        'DONE',
        'GOOD',
    ];

    private const RECOGNIZED_ASSY_STATUSES = [
        '',
        'IN_PROGRESS',
        'PROGRESS',
        'DONE',
        'COMPLETED',
        'DIRAKIT ULANG',
        'COMPLETED_PU',
        'HOLD',
        'DECLINE',
        'DECLINED',
        'SCRAP',
        'REWORK',
    ];

    private const QC_GOOD_GROUP = ['GOOD', 'GOOD_QC', 'PASS', 'ACC'];
    private const QC_HOLD_GROUP = ['HOLD_QC', 'HOLD'];
    private const QC_REWORK_GROUP = ['REWORK_QC', 'REWORK_ASSY'];
    private const WR_ACCEPTED_GROUP = ['ACCEPTED', 'ACC'];
    private const DECLINED_GROUP = ['DECLINE', 'DECLINED'];

    /**
     * Map raw normalized FA state ke [tahap, penanda, occurred_at].
     *
     * @param array<string, mixed> $state
     * @return array{tahap: PartTahap, penanda: ?PartPenanda, occurred_at: Carbon}
     */
    public function map(array $state): array
    {
        $masterStatus = $this->norm((string) ($state['master_status'] ?? ''));
        $assyStatus = $this->norm((string) ($state['assy_status'] ?? ''));
        $assyTestStatus = $this->norm((string) ($state['assy_test_status'] ?? ''));
        $qcStatus = $this->norm((string) ($state['qc_status'] ?? ''));
        $wrStatus = $this->norm((string) ($state['warehouse_receipt_status'] ?? ''));
        $verifiedStatus = $this->norm((string) ($state['verified_status'] ?? ''));
        $isDeclined = (bool) ($state['is_declined'] ?? false);

        $this->assertKnownStatuses(
            $masterStatus,
            $assyStatus,
            $assyTestStatus,
            $qcStatus,
            $wrStatus,
            $state
        );

        $allocatedTrayId = $state['allocated_tray_id'] ?? null;
        $hasActiveAssembly = !empty($state['has_active_assembly']);
        $finishedAt = $this->parseTs($state['finished_at'] ?? null);
        $startedAt = $this->parseTs($state['started_at'] ?? null);
        $assyCreatedAt = $this->parseTs($state['assy_created_at'] ?? null);
        $assyTestedAt = $this->parseTs($state['assy_tested_at'] ?? null);
        $qcTestedAt = $this->parseTs($state['qc_tested_at'] ?? null);
        $wrAt = $this->parseTs($state['warehouse_receipt_at'] ?? null);
        $allocatedAt = $this->parseTs($state['allocated_at'] ?? null);
        $masterAt = $this->parseTs($state['master_updated_at'] ?? $state['master_created_at'] ?? null) ?? now();
        $shipmentAt = $this->parseTs($state['shipment_at'] ?? null);

        $inShipment = !empty($state['in_shipment']);

        // Evaluasi 8 Tahap (urut paling maju -> paling awal)
        if ($inShipment) {
            $tahap = PartTahap::Dikirim;
            $occurredAt = $shipmentAt ?? $wrAt ?? $masterAt;
        } elseif ($hasActiveAssembly && in_array($wrStatus, self::WR_ACCEPTED_GROUP, true)) {
            $tahap = PartTahap::SiapKirim;
            $occurredAt = $wrAt ?? $qcTestedAt ?? $masterAt;
        } elseif ($hasActiveAssembly && in_array($qcStatus, self::QC_GOOD_GROUP, true)) {
            $tahap = PartTahap::Receipts;
            $occurredAt = in_array($wrStatus, self::DECLINED_GROUP, true)
                ? ($wrAt ?? $qcTestedAt ?? $masterAt)
                : ($qcTestedAt ?? $masterAt);
        } elseif ($hasActiveAssembly && $assyTestStatus === 'GOOD') {
            $tahap = PartTahap::TF2;
            $occurredAt = $assyTestedAt ?? $finishedAt ?? $masterAt;
        } elseif ($hasActiveAssembly && $finishedAt !== null) {
            $tahap = PartTahap::TF1;
            $occurredAt = $assyTestedAt ?? $finishedAt;
        } elseif ($hasActiveAssembly && $finishedAt === null) {
            $tahap = PartTahap::Dirakit;
            $occurredAt = $startedAt ?? $assyCreatedAt ?? $allocatedAt ?? $masterAt;
        } elseif ($allocatedTrayId !== null) {
            $tahap = PartTahap::DiTray;
            $occurredAt = $allocatedAt ?? $masterAt;
        } else {
            $tahap = PartTahap::Tersedia;
            $occurredAt = $masterAt;
        }

        // Evaluasi 3 Penanda (terpisah dari Tahap)
        $penanda = $this->resolvePenanda(
            $masterStatus,
            $assyStatus,
            $assyTestStatus,
            $qcStatus,
            $wrStatus,
            $verifiedStatus,
            $isDeclined
        );

        return [
            'tahap' => $tahap,
            'penanda' => $penanda,
            'occurred_at' => $occurredAt,
        ];
    }

    private function resolvePenanda(
        string $masterStatus,
        string $assyStatus,
        string $assyTestStatus,
        string $qcStatus,
        string $wrStatus,
        string $verifiedStatus,
        bool $isDeclined
    ): ?PartPenanda {
        if ($masterStatus === 'SCRAP' || $assyStatus === 'SCRAP') {
            return PartPenanda::Scrap;
        }

        if (
            in_array($masterStatus, self::DECLINED_GROUP, true)
            || in_array($assyStatus, self::DECLINED_GROUP, true)
            || in_array($wrStatus, self::DECLINED_GROUP, true)
            || in_array($verifiedStatus, self::DECLINED_GROUP, true)
            || $isDeclined
        ) {
            return PartPenanda::Declined;
        }

        if (
            in_array($masterStatus, ['HOLD', 'PENDING VERIF ADMIN'], true)
            || $this->isAssyTestFailed($assyTestStatus)
            || in_array($qcStatus, self::QC_HOLD_GROUP, true)
        ) {
            return PartPenanda::Hold;
        }

        if (in_array($qcStatus, self::QC_REWORK_GROUP, true) || $masterStatus === 'REWORK') {
            return PartPenanda::Hold;
        }

        return null;
    }

    /**
     * @param array<string, mixed> $rawState
     */
    private function assertKnownStatuses(
        string $masterStatus,
        string $assyStatus,
        string $assyTestStatus,
        string $qcStatus,
        string $wrStatus,
        array $rawState
    ): void {
        if ($masterStatus === '' || !in_array($masterStatus, self::RECOGNIZED_MASTER_STATUSES, true)) {
            throw new UnmappableFaStateException("Status master_stocks tidak dikenal: '{$masterStatus}'", $rawState);
        }

        if ($assyStatus !== '' && !in_array($assyStatus, self::RECOGNIZED_ASSY_STATUSES, true)) {
            throw new UnmappableFaStateException("Status assemblies tidak dikenal: '{$assyStatus}'", $rawState);
        }

        if (
            $assyTestStatus !== ''
            && !in_array($assyTestStatus, ['PENDING', 'GOOD'], true)
            && !$this->isAssyTestFailed($assyTestStatus)
        ) {
            throw new UnmappableFaStateException("Status assy_test_status tidak dikenal: '{$assyTestStatus}'", $rawState);
        }

        $knownQc = array_merge(['', 'PENDING'], self::QC_GOOD_GROUP, self::QC_HOLD_GROUP, self::QC_REWORK_GROUP);
        if (!in_array($qcStatus, $knownQc, true)) {
            throw new UnmappableFaStateException("Status qc_status tidak dikenal: '{$qcStatus}'", $rawState);
        }

        $knownWr = array_merge(['', 'PENDING'], self::WR_ACCEPTED_GROUP, self::DECLINED_GROUP);
        if (!in_array($wrStatus, $knownWr, true)) {
            throw new UnmappableFaStateException("Status warehouse_receipt_status tidak dikenal: '{$wrStatus}'", $rawState);
        }
    }

    private function isAssyTestFailed(string $assyTestStatus): bool
    {
        if ($assyTestStatus === '') {
            return false;
        }

        return str_contains($assyTestStatus, 'HOLD')
            || str_contains($assyTestStatus, 'NOT GOOD')
            || str_contains($assyTestStatus, 'FAIL');
    }

    private function norm(string $value): string
    {
        return strtoupper(trim($value));
    }

    private function parseTs(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        return Carbon::parse((string) $value);
    }
}
