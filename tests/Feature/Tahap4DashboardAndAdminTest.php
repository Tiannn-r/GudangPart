<?php

namespace Tests\Feature;

use App\Models\AssembledSet;
use App\Models\AssembledSetPart;
use App\Models\IncomingBatch;
use App\Models\Maker;
use App\Models\Part;
use App\Models\PartUnit;
use App\Models\PartUnitComponent;
use App\Models\Product;
use App\Models\Shift;
use App\Services\DirectorDashboardService;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class Tahap4DashboardAndAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_director_dashboard_kpis_two_way_search_maker_matrix_and_csv_export(): void
    {
        $makerMain = Maker::create(['code' => 'MKR-A', 'name' => 'Line Internal A', 'category' => 'internal']);
        $makerComp = Maker::create(['code' => 'MKR-B', 'name' => 'Vendor Komponen B', 'category' => 'external']);

        $shift1 = Shift::where('code', Shift::CODE_SHIFT_1)->firstOrFail();
        $shift3 = Shift::where('code', Shift::CODE_SHIFT_3)->firstOrFail();
        $p9 = Product::where('code', 'P9')->firstOrFail();
        $s01 = Product::create(['code' => 'S01', 'name' => 'Final Assy S01', 'is_active' => true]);

        $part15 = Part::where('part_code', '15')->firstOrFail();
        $part9 = Part::where('part_code', '9')->firstOrFail();
        $part4 = Part::where('part_code', '4')->firstOrFail();

        // 1. Unit Tersedia tanpa maker
        PartUnit::create([
            'part_id' => $part15->id,
            'serial_number' => 'FREE-15-01',
            'status' => PartUnit::STATUS_TERSEDIA,
        ]);

        // 2. Unit Part 15 buatan MKR-A, namun sub-komponen Part 9 buatan MKR-B (Shift 3, 2026-11-30)
        $active15 = PartUnit::create([
            'part_id' => $part15->id,
            'serial_number' => 'P9-15-ACTIVE',
            'maker_id' => $makerMain->id,
            'shift_id' => $shift1->id,
            'production_date' => '2026-12-01',
            'allocated_product_id' => $p9->id,
            'status' => PartUnit::STATUS_DONE,
        ]);

        PartUnitComponent::create([
            'part_unit_id' => $active15->id,
            'component_part_id' => $part9->id,
            'maker_id' => $makerComp->id,
            'shift_id' => $shift3->id,
            'production_date' => '2026-11-30',
        ]);
        PartUnitComponent::create([
            'part_unit_id' => $active15->id,
            'component_part_id' => $part4->id,
            'maker_id' => $makerMain->id,
            'shift_id' => $shift1->id,
            'production_date' => '2026-12-01',
        ]);

        // 3. Unit lama yang pernah diganti (Hold, S01/P9)
        $replaced15 = PartUnit::create([
            'part_id' => $part15->id,
            'serial_number' => 'P9-15-OLD',
            'maker_id' => $makerMain->id,
            'shift_id' => $shift1->id,
            'production_date' => '2026-12-01',
            'allocated_product_id' => $p9->id,
            'status' => PartUnit::STATUS_HOLD,
            'is_replaced_from_assy' => true,
            'last_reason' => 'Retak',
        ]);

        // 4. Unit Good di S01
        PartUnit::create([
            'part_id' => $part15->id,
            'serial_number' => 'S01-15-01',
            'maker_id' => $makerMain->id,
            'shift_id' => $shift1->id,
            'production_date' => '2026-12-01',
            'allocated_product_id' => $s01->id,
            'status' => PartUnit::STATUS_DONE,
        ]);

        $set = AssembledSet::create([
            'product_id' => $p9->id,
            'external_assembly_id' => 7001,
            'tray_code' => 'WH/ASSY/000700',
            'set_number' => 1,
            'primary_sn' => 'P9-15-ACTIVE',
            'assy_status' => 'Good',
            'tf1_status' => 'Good',
            'qc_status' => 'GOOD',
            'wh_status' => 'ACCEPTED',
            'do_number' => '009/SJ/PPIC/12/2026',
        ]);

        AssembledSetPart::create([
            'assembled_set_id' => $set->id,
            'part_unit_id' => $replaced15->id,
            'link_status' => AssembledSetPart::LINK_REPLACED,
            'linked_at' => now()->subHour(),
            'replaced_at' => now(),
            'replace_reason' => 'Retak',
        ]);
        AssembledSetPart::create([
            'assembled_set_id' => $set->id,
            'part_unit_id' => $active15->id,
            'link_status' => AssembledSetPart::LINK_ACTIVE,
            'linked_at' => now(),
        ]);

        // Dashboard utama & KPI cache
        $this->get('/')
            ->assertOk()
            ->assertSee('Dashboard Direktur')
            ->assertSee('P9-15-ACTIVE')
            ->assertSee('FREE-15-01');
        $this->assertTrue(Cache::has(DirectorDashboardService::KPI_CACHE_KEY));

        // Filter Maker=MKR-B + Shift 3 + Tanggal -> temukan P9-15-ACTIVE lewat sub-komponen Part 9!
        $this->get("/?maker_id={$makerComp->id}&shift_id={$shift3->id}&date_from=2026-11-30&date_to=2026-11-30")
            ->assertOk()
            ->assertSee('P9-15-ACTIVE')
            ->assertDontSee('S01-15-01');

        // Arah 2 di Tab Set Rakitan: filter Maker MKR-B harus memunculkan Set yang terdampak!
        $this->get("/?tab=sets&maker_id={$makerComp->id}&shift_id={$shift3->id}")
            ->assertOk()
            ->assertSee('P9-15-ACTIVE')
            ->assertSee('WH/ASSY/000700');

        // Filter "Belum Ada Maker"
        $this->get('/?maker_id=unassigned')
            ->assertOk()
            ->assertSee('FREE-15-01')
            ->assertDontSee('P9-15-ACTIVE');

        // Arah 1: Klik 1 Set -> pohon lengkap part aktif, sub-komponen, dan riwayat REPLACED
        $this->get("/sets/{$set->id}")
            ->assertOk()
            ->assertSee('P9-15-ACTIVE')
            ->assertSee('Vendor Komponen B')
            ->assertSee('P9-15-OLD')
            ->assertSee('REPLACED')
            ->assertSee('Retak');

        // Tab Ringkasan per Maker
        $this->get('/?tab=makers')
            ->assertOk()
            ->assertSee('Line Internal A')
            ->assertSee('33.3%'); // 1 Hold dari 3 unit milik MKR-A = 33.3%

        // Export CSV streamed
        $csvRes = $this->get('/export?status=HOLD_NG');
        $csvRes->assertOk();
        $csv = $csvRes->streamedContent();
        $this->assertStringContainsString('P9-15-OLD', $csv);
        $this->assertStringNotContainsString('S01-15-01', $csv);
    }

    public function test_admin_crud_for_makers_shifts_parts_and_product_api_tokens(): void
    {
        // Maker CRUD
        $this->post('/admin/makers', [
            'code' => 'MKR-NEW',
            'name' => 'Vendor Baru',
            'category' => 'external',
            'is_active' => '1',
        ])->assertRedirect('/admin/makers');

        $maker = Maker::where('code', 'MKR-NEW')->firstOrFail();
        $this->put("/admin/makers/{$maker->id}", [
            'code' => 'MKR-NEW',
            'name' => 'Vendor Baru Updated',
            'category' => 'external',
            'is_active' => '1',
        ])->assertRedirect('/admin/makers');
        $this->assertSame('Vendor Baru Updated', $maker->fresh()->name);

        // Shift CRUD
        $this->post('/admin/shifts', [
            'code' => 'SHIFT_4',
            'name' => 'Shift Khusus',
            'start_time' => '07:00',
            'end_time' => '15:00',
            'is_active' => '1',
        ])->assertRedirect('/admin/shifts');
        $this->assertDatabaseHas('shifts', ['code' => 'SHIFT_4']);

        // Part + Composite Recipe CRUD
        $part9 = Part::where('part_code', '9')->firstOrFail();
        $this->post('/admin/parts', [
            'part_code' => '20',
            'name' => 'Part 20 Gabungan',
            'role' => 'main',
            'is_composite' => '1',
            'component_ids' => [$part9->id],
        ])->assertRedirect('/admin/parts');

        $part20 = Part::where('part_code', '20')->with('componentParts')->firstOrFail();
        $this->assertTrue($part20->is_composite);
        $this->assertCount(1, $part20->componentParts);

        // Product + API Token Generate & Revoke
        $this->post('/admin/products', [
            'code' => 'S02',
            'name' => 'Final Assy S02',
            'is_active' => '1',
        ])->assertRedirect('/admin/products');

        $s02 = Product::where('code', 'S02')->firstOrFail();
        $tokenRes = $this->post("/admin/products/{$s02->id}/tokens", ['token_name' => 's02-client']);
        $tokenRes->assertRedirect('/admin/products');
        $plainText = session('generated_token.plain_text');
        $this->assertNotEmpty($plainText);

        // Token baru bisa langsung mengakses API v1 sebagai S02
        $this->withToken($plainText)->getJson('/api/v1/stock/available')->assertOk();

        // Revoke token -> tidak bisa akses lagi (reset guard cache di test)
        $tokenId = $s02->tokens()->firstOrFail()->id;
        $this->delete("/admin/products/{$s02->id}/tokens/{$tokenId}")->assertRedirect('/admin/products');
        $this->app['auth']->forgetGuards();
        $this->withToken($plainText)->getJson('/api/v1/stock/available')->assertStatus(401);
    }

    public function test_incoming_batch_handles_shift_3_midnight_composite_parts_and_single_unit_override(): void
    {
        $maker1 = Maker::create(['code' => 'MKR-1', 'name' => 'Maker Satu', 'category' => 'internal']);
        $maker2 = Maker::create(['code' => 'MKR-2', 'name' => 'Maker Dua', 'category' => 'external']);

        $part15 = Part::where('part_code', '15')->firstOrFail();
        $part9 = Part::where('part_code', '9')->firstOrFail();
        $part4 = Part::where('part_code', '4')->firstOrFail();
        $shift1 = Shift::where('code', Shift::CODE_SHIFT_1)->firstOrFail();
        $shift3 = Shift::where('code', Shift::CODE_SHIFT_3)->firstOrFail();

        // Simulasikan jam overlap 06:15 WIB -> form menampilkan peringatan overlap
        Carbon::setTestNow(Carbon::parse('2026-12-01 06:15:00', 'Asia/Jakarta'));
        $this->get('/admin/incoming-batches')
            ->assertOk()
            ->assertSee('Jam overlap (06:00–06:30)');

        // Simulasikan input Shift 3 pukul 02:00 tanpa tanggal manual -> otomatis tercatat kemarin (2026-11-30)
        Carbon::setTestNow(Carbon::parse('2026-12-01 02:00:00', 'Asia/Jakarta'));
        $res = $this->post('/admin/incoming-batches', [
            'part_id' => $part15->id,
            'shift_id' => $shift3->id,
            'production_date' => '',
            'default_maker_id' => $maker1->id,
            'serial_numbers' => "SN15-BATCH-1\nSN15-BATCH-2\nSN15-BATCH-1",
            'components' => [
                $part9->id => ['maker_id' => $maker2->id],
                $part4->id => ['maker_id' => $maker1->id, 'shift_id' => $shift1->id, 'production_date' => '2026-11-30'],
            ],
        ]);
        Carbon::setTestNow();

        $res->assertRedirect('/admin/incoming-batches');
        $summary = session('batch_result');
        $this->assertSame(2, $summary['created_count']);
        $this->assertSame('2026-11-30', $summary['production_date']);

        $batch = IncomingBatch::firstOrFail();
        $this->assertSame('2026-11-30', $batch->production_date->toDateString());

        $u1 = PartUnit::where('serial_number', 'SN15-BATCH-1')->firstOrFail();
        $this->assertSame($maker1->id, $u1->maker_id);
        $this->assertSame('2026-11-30', $u1->production_date->toDateString());
        $this->assertCount(2, $u1->components);

        // Pengecualian edit maker/shift untuk 1 SN tertentu
        $this->patch("/admin/part-units/{$u1->id}", [
            'maker_id' => $maker2->id,
            'shift_id' => $shift1->id,
            'production_date' => '2026-12-01',
        ])->assertRedirect();

        $u1->refresh();
        $this->assertSame($maker2->id, $u1->maker_id);
        $this->assertSame($shift1->id, $u1->shift_id);
        $this->assertSame('2026-12-01', $u1->production_date->toDateString());
    }
}
