<?php

namespace Tests\Feature;

use App\Enums\PartTahap;
use App\Models\FaSyncAnomaly;
use App\Models\FaSyncRun;
use App\Models\Maker;
use App\Models\PartUnit;
use App\Models\Product;
use App\Services\FaSync\FaPullService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FaPullServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        Config::set('database.connections.fa_p9', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        DB::purge('fa_p9');

        $this->createMockFaViews();

        Config::set('gudang.fa_pull_enabled', true);
        Config::set('gudang.chunk_sleep_ms', 0);
        Config::set('gudang.manual_cooldown_seconds', 90);
        Config::set('gudang.max_change_count', 500);
        Config::set('gudang.max_change_percent', 10);
        Cache::store('file')->flush();
    }

    private function createMockFaViews(): void
    {
        $conn = DB::connection('fa_p9');

        $conn->statement('CREATE TABLE v_gp_master_stocks (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            sn TEXT, part_type TEXT, status TEXT, allocated_tray_id INTEGER,
            allocated_at TEXT, used_at TEXT, is_replaced_from_assy INTEGER DEFAULT 0,
            created_at TEXT, updated_at TEXT
        )');

        $conn->statement('CREATE TABLE v_gp_trays (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            tray_code TEXT, source_document_mo TEXT, status TEXT,
            return_verified INTEGER DEFAULT 0, created_at TEXT, updated_at TEXT
        )');

        $conn->statement('CREATE TABLE v_gp_assemblies (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            tray_id INTEGER, set_number INTEGER, part15_sn TEXT, part12_sn TEXT, part1_sn TEXT,
            status TEXT, assy_test_status TEXT, assy_tested_at TEXT, assy_doc_number TEXT,
            qc_status TEXT, qc_tested_at TEXT, warehouse_receipt_status TEXT, warehouse_receipt_at TEXT,
            verified_status TEXT, is_declined INTEGER DEFAULT 0, is_reregistered INTEGER DEFAULT 0,
            started_at TEXT, finished_at TEXT, created_at TEXT, updated_at TEXT
        )');

        $conn->statement('CREATE TABLE v_gp_do_items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            delivery_order_id INTEGER, serial_number TEXT, do_date TEXT, do_status TEXT,
            created_at TEXT, updated_at TEXT
        )');

        $conn->statement('CREATE TABLE v_gp_standalone_pl_active (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            pl_number TEXT, label_date TEXT, crates_json TEXT, is_consumed INTEGER DEFAULT 0,
            created_at TEXT, updated_at TEXT
        )');
    }

    public function test_initial_full_pull_propagates_set_stages_ignores_dup_do_and_quarantines_anomalies(): void
    {
        $fa = DB::connection('fa_p9');
        $now = '2026-12-01 10:00:00';

        $fa->table('v_gp_trays')->insert([
            'id' => 1,
            'tray_code' => 'WH/ASSY/000001',
            'source_document_mo' => 'WH/WO/000901',
            'status' => 'ACTIVE',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // Set 1: Dikirim via Standalone PL (is_consumed = 0) + Set propagation Part 15 -> Part 12 & 1
        $fa->table('v_gp_master_stocks')->insert([
            ['id' => 1, 'sn' => 'm1104801', 'part_type' => '15', 'status' => 'Supplied', 'allocated_tray_id' => 1, 'allocated_at' => $now, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 2, 'sn' => 'p12-001', 'part_type' => '12', 'status' => 'Supplied', 'allocated_tray_id' => 1, 'allocated_at' => $now, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 3, 'sn' => 'p1-001', 'part_type' => '1', 'status' => 'Supplied', 'allocated_tray_id' => 1, 'allocated_at' => $now, 'created_at' => $now, 'updated_at' => $now],
            // Archived DUP-DO should NOT mark as Dikirim
            ['id' => 4, 'sn' => 'm1104795', 'part_type' => '15', 'status' => 'Tersedia', 'allocated_tray_id' => null, 'allocated_at' => null, 'created_at' => $now, 'updated_at' => $now],
            // Anomaly row
            ['id' => 5, 'sn' => 'anom-001', 'part_type' => '1', 'status' => 'STATUS_ANEH', 'allocated_tray_id' => null, 'allocated_at' => null, 'created_at' => $now, 'updated_at' => $now],
        ]);

        // Archived Dirakit Ulang row should be ignored
        $fa->table('v_gp_assemblies')->insert([
            [
                'id' => 1, 'tray_id' => 1, 'set_number' => 9, 'part15_sn' => 'M1104795', 'part12_sn' => 'X', 'part1_sn' => 'Y',
                'status' => 'Dirakit Ulang', 'assy_test_status' => 'GOOD', 'qc_status' => 'GOOD_QC',
                'warehouse_receipt_status' => 'ACCEPTED', 'finished_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ],
            [
                'id' => 2, 'tray_id' => 1, 'set_number' => 1, 'part15_sn' => 'M1104801', 'part12_sn' => 'P12-001', 'part1_sn' => 'P1-001',
                'status' => 'DONE', 'assy_test_status' => 'GOOD', 'qc_status' => 'GOOD_QC',
                'warehouse_receipt_status' => 'ACCEPTED', 'finished_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ],
        ]);

        $fa->table('v_gp_do_items')->insert([
            ['id' => 1, 'delivery_order_id' => 10, 'serial_number' => 'M1104795 (DUP-DO10)', 'do_date' => $now, 'do_status' => 'DONE', 'created_at' => $now, 'updated_at' => $now],
        ]);

        $fa->table('v_gp_standalone_pl_active')->insert([
            ['id' => 1, 'pl_number' => 'PL-01', 'label_date' => '2026-12-02 08:00:00', 'crates_json' => json_encode([['items' => [['serial_number' => 'M1104801']]]]), 'is_consumed' => 0, 'created_at' => $now, 'updated_at' => $now],
        ]);

        $p9 = Product::where('code', 'P9')->firstOrFail();
        /** @var FaPullService $service */
        $service = app(FaPullService::class);

        $res = $service->pull($p9, 'full', 'cli', true);
        $this->assertTrue($res['ok']);

        // 4 valid units saved, 1 anomaly quarantined
        $this->assertSame(4, PartUnit::where('product_id', $p9->id)->count());
        $this->assertSame(1, FaSyncAnomaly::where('product_id', $p9->id)->where('sn', 'ANOM-001')->count());

        $u15 = PartUnit::where('sn', 'M1104801')->firstOrFail();
        $u12 = PartUnit::where('sn', 'P12-001')->firstOrFail();
        $u1 = PartUnit::where('sn', 'P1-001')->firstOrFail();
        $uSterile = PartUnit::where('sn', 'M1104795')->firstOrFail();

        $this->assertSame(PartTahap::Dikirim, $u15->tahap);
        $this->assertSame(PartTahap::Dikirim, $u12->tahap);
        $this->assertSame(PartTahap::Dikirim, $u1->tahap);
        $this->assertSame('WH/ASSY/000001#01', $u15->set_code);
        $this->assertSame('WH/WO/000901', $u15->wo_number);

        // Clean-slate sterile check (DUP-DO10 ignored, Dirakit Ulang ignored)
        $this->assertSame(PartTahap::Tersedia, $uSterile->tahap);
        $this->assertNull($uSterile->set_code);
        $this->assertNull($uSterile->wo_number);

        // Assign maker and test clean-slate backward move preserves maker_id!
        $abdul = Maker::create(['name' => 'Abdul']);
        $u15->update(['maker_id' => $abdul->id]);

        $fa->table('v_gp_master_stocks')->where('id', 1)->update([
            'status' => 'Tersedia',
            'allocated_tray_id' => null,
            'updated_at' => now()->addMinute()->toDateTimeString(),
        ]);

        Config::set('gudang.max_change_percent', 100);
        $res2 = $service->pull($p9, 'delta', 'cron', false);
        $this->assertTrue($res2['ok']);

        $u15->refresh();
        $this->assertSame(PartTahap::Tersedia, $u15->tahap);
        $this->assertNull($u15->set_code);
        $this->assertSame($abdul->id, $u15->maker_id);
        $this->assertSame(2, $u15->statusLogs()->count());
    }

    public function test_circuit_breaker_rolls_back_and_manual_cooldown_blocks_rapid_clicks(): void
    {
        $fa = DB::connection('fa_p9');
        $now = '2026-12-01 10:00:00';

        $fa->table('v_gp_master_stocks')->insert([
            ['id' => 1, 'sn' => 'SN-1', 'part_type' => '1', 'status' => 'Tersedia', 'allocated_tray_id' => null, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 2, 'sn' => 'SN-2', 'part_type' => '1', 'status' => 'Tersedia', 'allocated_tray_id' => null, 'created_at' => $now, 'updated_at' => $now],
        ]);

        $p9 = Product::where('code', 'P9')->firstOrFail();
        /** @var FaPullService $service */
        $service = app(FaPullService::class);

        // Initial pull succeeds
        $res1 = $service->pull($p9, 'full', 'manual', true);
        $this->assertTrue($res1['ok']);

        // Immediate second manual click hits 90s cooldown
        $resCooldown = $service->pull($p9, 'delta', 'manual', false);
        $this->assertFalse($resCooldown['ok']);
        $this->assertSame('cooldown', $resCooldown['status']);

        // Circuit breaker: max_change_percent = 10%, changing 2 of 2 units (100%) on non-initial cron run aborts & rolls back
        $fa->table('v_gp_master_stocks')->update(['status' => 'Hold', 'updated_at' => '2026-12-02 10:00:00']);
        $resAbort = $service->pull($p9, 'full', 'cron', false);
        $this->assertFalse($resAbort['ok']);
        $this->assertSame('aborted_threshold', $resAbort['status']);

        $this->assertSame(PartTahap::Tersedia, PartUnit::where('sn', 'SN-1')->firstOrFail()->tahap);
        $this->assertSame('aborted_threshold', FaSyncRun::latest('id')->firstOrFail()->status);
    }
}
