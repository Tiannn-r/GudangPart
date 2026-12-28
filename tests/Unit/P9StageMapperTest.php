<?php

namespace Tests\Unit;

use App\Enums\PartPenanda;
use App\Enums\PartTahap;
use App\Exceptions\UnmappableFaStateException;
use App\Services\FaSync\P9StageMapper;
use PHPUnit\Framework\TestCase;

class P9StageMapperTest extends TestCase
{
    private P9StageMapper $mapper;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mapper = new P9StageMapper();
    }

    public function test_maps_all_eight_stages_correctly(): void
    {
        // 8. Tersedia
        $res = $this->mapper->map([
            'master_status' => 'Tersedia',
            'allocated_tray_id' => null,
            'has_active_assembly' => false,
        ]);
        $this->assertSame(PartTahap::Tersedia, $res['tahap']);
        $this->assertNull($res['penanda']);

        // 7. Di Tray
        $res = $this->mapper->map([
            'master_status' => 'Supplied',
            'allocated_tray_id' => 10,
            'has_active_assembly' => false,
        ]);
        $this->assertSame(PartTahap::DiTray, $res['tahap']);

        // 6. Dirakit
        $res = $this->mapper->map([
            'master_status' => 'Supplied',
            'allocated_tray_id' => 10,
            'has_active_assembly' => true,
            'finished_at' => null,
        ]);
        $this->assertSame(PartTahap::Dirakit, $res['tahap']);

        // 5. TF1
        $res = $this->mapper->map([
            'master_status' => 'Supplied',
            'allocated_tray_id' => 10,
            'has_active_assembly' => true,
            'finished_at' => '2026-12-01 10:00:00',
            'assy_test_status' => 'PENDING',
        ]);
        $this->assertSame(PartTahap::TF1, $res['tahap']);

        // 4. TF2
        $res = $this->mapper->map([
            'master_status' => 'Supplied',
            'allocated_tray_id' => 10,
            'has_active_assembly' => true,
            'finished_at' => '2026-12-01 10:00:00',
            'assy_test_status' => 'GOOD',
            'qc_status' => 'PENDING',
        ]);
        $this->assertSame(PartTahap::TF2, $res['tahap']);

        // 3. Receipts
        $res = $this->mapper->map([
            'master_status' => 'Supplied',
            'allocated_tray_id' => 10,
            'has_active_assembly' => true,
            'finished_at' => '2026-12-01 10:00:00',
            'assy_test_status' => 'GOOD',
            'qc_status' => 'GOOD_QC',
            'warehouse_receipt_status' => 'PENDING',
        ]);
        $this->assertSame(PartTahap::Receipts, $res['tahap']);

        // 2. Siap Kirim
        $res = $this->mapper->map([
            'master_status' => 'Supplied',
            'allocated_tray_id' => 10,
            'has_active_assembly' => true,
            'finished_at' => '2026-12-01 10:00:00',
            'assy_test_status' => 'GOOD',
            'qc_status' => 'GOOD_QC',
            'warehouse_receipt_status' => 'ACCEPTED',
        ]);
        $this->assertSame(PartTahap::SiapKirim, $res['tahap']);

        // 1. Dikirim
        $res = $this->mapper->map([
            'master_status' => 'Supplied',
            'allocated_tray_id' => 10,
            'has_active_assembly' => true,
            'finished_at' => '2026-12-01 10:00:00',
            'assy_test_status' => 'GOOD',
            'qc_status' => 'GOOD_QC',
            'warehouse_receipt_status' => 'ACCEPTED',
            'in_shipment' => true,
            'shipment_at' => '2026-12-02 09:00:00',
        ]);
        $this->assertSame(PartTahap::Dikirim, $res['tahap']);
    }

    public function test_maps_three_flags_and_special_fa_statuses(): void
    {
        // Pending Verif Admin -> Hold
        $res = $this->mapper->map([
            'master_status' => 'Pending Verif Admin',
            'allocated_tray_id' => null,
        ]);
        $this->assertSame(PartTahap::Tersedia, $res['tahap']);
        $this->assertSame(PartPenanda::Hold, $res['penanda']);

        // Declined at Receipts -> Receipts + Declined
        $res = $this->mapper->map([
            'master_status' => 'Supplied',
            'allocated_tray_id' => 10,
            'has_active_assembly' => true,
            'finished_at' => '2026-12-01 10:00:00',
            'assy_test_status' => 'GOOD',
            'qc_status' => 'PASS',
            'warehouse_receipt_status' => 'DECLINED',
        ]);
        $this->assertSame(PartTahap::Receipts, $res['tahap']);
        $this->assertSame(PartPenanda::Declined, $res['penanda']);

        // Failed TF1 (NOT GOOD) -> TF1 + Hold
        $res = $this->mapper->map([
            'master_status' => 'Supplied',
            'allocated_tray_id' => 10,
            'has_active_assembly' => true,
            'finished_at' => '2026-12-01 10:00:00',
            'assy_test_status' => 'NOT GOOD - LEAK',
        ]);
        $this->assertSame(PartTahap::TF1, $res['tahap']);
        $this->assertSame(PartPenanda::Hold, $res['penanda']);

        // Rework at QC -> TF2 + Hold (Rework dipetakan ke Hold)
        $res = $this->mapper->map([
            'master_status' => 'Supplied',
            'allocated_tray_id' => 10,
            'has_active_assembly' => true,
            'finished_at' => '2026-12-01 10:00:00',
            'assy_test_status' => 'GOOD',
            'qc_status' => 'REWORK_QC',
        ]);
        $this->assertSame(PartTahap::TF2, $res['tahap']);
        $this->assertSame(PartPenanda::Hold, $res['penanda']);

        // Scrap preserves last stage
        $res = $this->mapper->map([
            'master_status' => 'Supplied',
            'allocated_tray_id' => 10,
            'has_active_assembly' => true,
            'assy_status' => 'Scrap',
            'finished_at' => null,
        ]);
        $this->assertSame(PartTahap::Dirakit, $res['tahap']);
        $this->assertSame(PartPenanda::Scrap, $res['penanda']);
    }

    public function test_throws_unmappable_fa_state_exception_on_unknown_status(): void
    {
        $this->expectException(UnmappableFaStateException::class);

        $this->mapper->map([
            'master_status' => 'STATUS_ASING_XYZ',
            'allocated_tray_id' => null,
        ]);
    }
}
