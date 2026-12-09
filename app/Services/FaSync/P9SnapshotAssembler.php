<?php

namespace App\Services\FaSync;

use App\Enums\PartPenanda;
use App\Enums\PartTahap;
use App\Exceptions\UnmappableFaStateException;
use Carbon\Carbon;

class P9SnapshotAssembler
{
    public function __construct(
        private readonly P9StageMapper $mapper
    ) {
    }

    /**
     * Rakit seluruh raw data dari 5 flat VIEW FA menjadi unit siap simpan & daftar anomali.
     *
     * @param array{
     *     master_stocks: array<int, object>,
     *     trays: array<int, object>,
     *     assemblies: array<int, object>,
     *     do_items: array<int, object>,
     *     standalone_pl: array<int, object>
     * } $raw
     * @return array{
     *     units: array<int, array{
     *         fa_master_id: int,
     *         part_code: string,
     *         sn: string,
     *         set_code: ?string,
     *         wo_number: ?string,
     *         tahap: PartTahap,
     *         penanda: ?PartPenanda,
     *         occurred_at: Carbon,
     *         source_state: array<string, mixed>
     *     }>,
     *     anomalies: array<int, array{
     *         sn: string,
     *         part_type: string,
     *         reason: string,
     *         source_state: array<string, mixed>
     *     }>
     * }
     */
    public function assemble(array $raw): array
    {
        $traysById = [];
        foreach ($raw['trays'] as $tray) {
            $traysById[(int) $tray->id] = $tray;
        }

        // Index DO & Standalone PL berdasarkan SN Part 15 yang ternormalisasi
        $shipmentAtBySn = [];
        foreach ($raw['do_items'] as $doItem) {
            $rawSn = (string) ($doItem->serial_number ?? '');
            if ($rawSn === '' || preg_match('/\(DUP-DO/i', $rawSn)) {
                continue;
            }
            $sn = $this->normSn($rawSn);
            $shipmentAtBySn[$sn] = $doItem->do_date ?? $doItem->created_at ?? null;
        }

        foreach ($raw['standalone_pl'] as $pl) {
            $cratesRaw = $pl->crates_json ?? null;
            $decoded = is_string($cratesRaw) ? json_decode($cratesRaw, true) : (is_array($cratesRaw) ? $cratesRaw : null);
            if (!is_array($decoded)) {
                continue;
            }

            foreach ($this->extractSerialNumbers($decoded) as $rawSn) {
                if (preg_match('/\(DUP-DO/i', $rawSn)) {
                    continue;
                }
                $sn = $this->normSn($rawSn);
                if (!isset($shipmentAtBySn[$sn])) {
                    $shipmentAtBySn[$sn] = $pl->label_date ?? $pl->created_at ?? null;
                }
            }
        }

        // Index assemblies aktif per (tray_id + SN)
        $activeAssemblyByTraySn = [];
        foreach ($raw['assemblies'] as $assy) {
            $assyStatus = strtoupper(trim((string) ($assy->status ?? '')));
            if (in_array($assyStatus, ['DIRAKIT ULANG', 'COMPLETED_PU'], true) || !empty($assy->is_reregistered)) {
                continue;
            }

            $trayId = (int) ($assy->tray_id ?? 0);
            if ($trayId <= 0) {
                continue;
            }

            foreach ([$assy->part15_sn ?? null, $assy->part12_sn ?? null, $assy->part1_sn ?? null] as $memberSn) {
                if ($memberSn === null || trim((string) $memberSn) === '') {
                    continue;
                }
                $key = $trayId . '|' . $this->normSn((string) $memberSn);
                $existing = $activeAssemblyByTraySn[$key] ?? null;
                if ($existing === null || (int) $assy->id > (int) $existing->id) {
                    $activeAssemblyByTraySn[$key] = $assy;
                }
            }
        }

        $units = [];
        $anomalies = [];
        $part15SetMap = [];

        foreach ($raw['master_stocks'] as $stock) {
            $sn = $this->normSn((string) ($stock->sn ?? ''));
            $partCode = trim((string) ($stock->part_type ?? ''));
            if ($sn === '' || $partCode === '') {
                continue;
            }

            $masterStatus = strtoupper(trim((string) ($stock->status ?? '')));
            $allocatedTrayId = $stock->allocated_tray_id !== null ? (int) $stock->allocated_tray_id : null;

            // Aturan Clean-Slate: Tersedia tanpa tray = steril
            $isSterile = ($masterStatus === 'TERSEDIA' && $allocatedTrayId === null);

            $assembly = (!$isSterile && $allocatedTrayId !== null)
                ? ($activeAssemblyByTraySn[$allocatedTrayId . '|' . $sn] ?? null)
                : null;

            $tray = (!$isSterile && $allocatedTrayId !== null)
                ? ($traysById[$allocatedTrayId] ?? null)
                : null;

            $woNumber = null;
            if (!$isSterile && $allocatedTrayId !== null) {
                $woNumber = $this->nullIfEmpty($tray?->source_document_mo ?? null)
                    ?? $this->nullIfEmpty($assembly?->assy_doc_number ?? null);
            }

            $setCode = null;
            if ($assembly !== null && $assembly->set_number !== null) {
                $setNum = str_pad((string) ((int) $assembly->set_number), 2, '0', STR_PAD_LEFT);
                $docPrefix = $woNumber ?? "TRAY-{$allocatedTrayId}";
                $setCode = "{$docPrefix}#{$setNum}";
            }

            $part15Sn = $assembly !== null && !empty($assembly->part15_sn)
                ? $this->normSn((string) $assembly->part15_sn)
                : ($partCode === '15' && $setCode !== null ? $sn : null);

            $inShipment = false;
            $shipmentAt = null;
            if ($part15Sn !== null && isset($shipmentAtBySn[$part15Sn])) {
                $inShipment = true;
                $shipmentAt = $shipmentAtBySn[$part15Sn];
            }

            $sourceState = [
                'fa_master_id' => (int) $stock->id,
                'part_type' => $partCode,
                'sn' => $sn,
                'master_status' => $stock->status ?? null,
                'allocated_tray_id' => $allocatedTrayId,
                'allocated_at' => $stock->allocated_at ?? null,
                'master_created_at' => $stock->created_at ?? null,
                'master_updated_at' => $stock->updated_at ?? null,
                'has_active_assembly' => $assembly !== null,
                'assy_id' => $assembly?->id ?? null,
                'assy_status' => $assembly?->status ?? null,
                'assy_test_status' => $assembly?->assy_test_status ?? null,
                'assy_tested_at' => $assembly?->assy_tested_at ?? null,
                'qc_status' => $assembly?->qc_status ?? null,
                'qc_tested_at' => $assembly?->qc_tested_at ?? null,
                'warehouse_receipt_status' => $assembly?->warehouse_receipt_status ?? null,
                'warehouse_receipt_at' => $assembly?->warehouse_receipt_at ?? null,
                'verified_status' => $assembly?->verified_status ?? null,
                'is_declined' => (bool) ($assembly?->is_declined ?? false),
                'started_at' => $assembly?->started_at ?? null,
                'finished_at' => $assembly?->finished_at ?? null,
                'assy_created_at' => $assembly?->created_at ?? null,
                'in_shipment' => $inShipment,
                'shipment_at' => $shipmentAt,
                'set_code' => $setCode,
                'wo_number' => $woNumber,
            ];

            try {
                $mapped = $this->mapper->map($sourceState);
            } catch (UnmappableFaStateException $e) {
                $anomalies[] = [
                    'sn' => $sn,
                    'part_type' => $partCode,
                    'reason' => $e->reason,
                    'source_state' => $e->sourceState,
                ];
                continue;
            }

            $idx = count($units);
            $units[] = [
                'fa_master_id' => (int) $stock->id,
                'part_code' => $partCode,
                'sn' => $sn,
                'set_code' => $setCode,
                'wo_number' => $woNumber,
                'tahap' => $mapped['tahap'],
                'penanda' => $mapped['penanda'],
                'occurred_at' => $mapped['occurred_at'],
                'source_state' => $sourceState,
            ];

            if ($partCode === '15' && $setCode !== null) {
                $part15SetMap[$setCode] = $units[$idx];
            }
        }

        // Propagasi tahap TF1 -> Dikirim dari Part 15 ke Part 12 & Part 1 dalam set aktif yang sama
        $propagatableStages = [
            PartTahap::TF1,
            PartTahap::TF2,
            PartTahap::Receipts,
            PartTahap::SiapKirim,
            PartTahap::Dikirim,
        ];

        foreach ($units as &$u) {
            if ($u['part_code'] === '15' || $u['set_code'] === null) {
                continue;
            }
            $p15 = $part15SetMap[$u['set_code']] ?? null;
            if ($p15 !== null && in_array($p15['tahap'], $propagatableStages, true)) {
                $u['tahap'] = $p15['tahap'];
                $u['occurred_at'] = $p15['occurred_at'];
            }
        }
        unset($u);

        return [
            'units' => $units,
            'anomalies' => $anomalies,
        ];
    }

    /**
     * @param array<mixed> $node
     * @return array<int, string>
     */
    private function extractSerialNumbers(array $node): array
    {
        $sns = [];
        foreach ($node as $key => $val) {
            if (is_array($val)) {
                array_push($sns, ...$this->extractSerialNumbers($val));
            } elseif (is_string($val) && in_array(strtolower((string) $key), ['serial_number', 'sn', 'part15_sn'], true)) {
                $trimmed = trim($val);
                if ($trimmed !== '') {
                    $sns[] = $trimmed;
                }
            }
        }

        return $sns;
    }

    private function normSn(string $sn): string
    {
        return strtoupper(trim($sn));
    }

    private function nullIfEmpty(mixed $value): ?string
    {
        $str = trim((string) ($value ?? ''));

        return $str === '' ? null : $str;
    }
}
