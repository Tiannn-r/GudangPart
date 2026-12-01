<?php

namespace Tests\Feature;

use App\Models\Maker;
use App\Models\Part;
use App\Models\PartUnit;
use App\Models\PartUnitComponent;
use App\Models\Product;
use App\Services\PartQueryService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class Tahap4WebAndTwoWaySearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Cache::store('file')->forget(PartQueryService::KPI_CACHE_KEY);
    }

    public function test_dashboard_kpis_are_cached_in_file_and_two_way_maker_search_finds_composite_parts(): void
    {
        $part1 = Part::where('part_code', '1')->firstOrFail();
        $part12 = Part::where('part_code', '12')->firstOrFail();
        $part15 = Part::where('part_code', '15')->firstOrFail();
        $part9 = Part::where('part_code', '9')->firstOrFail();
        $part4 = Part::where('part_code', '4')->firstOrFail();
        $p9 = Product::where('code', 'P9')->firstOrFail();

        $makerUtama = Maker::create(['name' => 'Maker Utama']);
        $makerSembilan = Maker::create(['name' => 'Maker Sembilan']);
        $makerEmpat = Maker::create(['name' => 'Maker Empat']);

        PartUnit::create([
            'part_id' => $part1->id,
            'serial_number' => 'SN1-AAA',
            'maker_id' => $makerUtama->id,
            'allocated_product_id' => $p9->id,
            'status' => PartUnit::STATUS_DONE,
            'set_code' => 'SN15-SET01',
            'last_event_at' => now(),
        ]);
        PartUnit::create([
            'part_id' => $part12->id,
            'serial_number' => 'SN12-AAA',
            'maker_id' => null,
            'allocated_product_id' => $p9->id,
            'status' => PartUnit::STATUS_HOLD,
            'set_code' => 'SN15-SET01',
            'last_event_at' => now(),
        ]);
        $composite15 = PartUnit::create([
            'part_id' => $part15->id,
            'serial_number' => 'SN15-SET01',
            'maker_id' => $makerUtama->id,
            'allocated_product_id' => null,
            'status' => PartUnit::STATUS_TERSEDIA,
            'set_code' => 'SN15-SET01',
            'last_event_at' => now(),
        ]);

        PartUnitComponent::create([
            'part_unit_id' => $composite15->id,
            'component_part_id' => $part9->id,
            'maker_id' => $makerSembilan->id,
        ]);
        PartUnitComponent::create([
            'part_unit_id' => $composite15->id,
            'component_part_id' => $part4->id,
            'maker_id' => $makerEmpat->id,
        ]);

        // 1. Halaman utama + cache file 3 menit
        $this->get('/')
            ->assertOk()
            ->assertSee('Total Part')
            ->assertSee('Tersedia')
            ->assertSee('Good')
            ->assertSee('Hold');

        $this->assertTrue(Cache::store('file')->has(PartQueryService::KPI_CACHE_KEY));
        $cached = Cache::store('file')->get(PartQueryService::KPI_CACHE_KEY);
        $this->assertSame(['total' => 3, 'tersedia' => 1, 'good' => 1, 'hold' => 1], $cached);

        // 2. Pencarian 2 arah by Maker komponen penyusun (Maker Sembilan) harus menemukan SN15-SET01
        $this->get('/?maker_id=' . $makerSembilan->id)
            ->assertOk()
            ->assertSee('SN15-SET01')
            ->assertDontSee('SN1-AAA');

        // 3. Filter Belum Ada Maker
        $this->get('/?maker_id=unassigned')
            ->assertOk()
            ->assertSee('SN12-AAA')
            ->assertDontSee('SN1-AAA');

        // 4. Filter Prefix SN / Set Code
        $this->get('/?q=SN12')
            ->assertOk()
            ->assertSee('SN12-AAA')
            ->assertDontSee('SN1-AAA');

        // 5. Tab Daftar Set & Endpoint Detail Set
        $this->get('/?tab=sets')
            ->assertOk()
            ->assertSee('SN15-SET01')
            ->assertSee('Maker Sembilan');

        $this->getJson('/sets/SN15-SET01')
            ->assertOk()
            ->assertJsonPath('set_code', 'SN15-SET01')
            ->assertJsonCount(3, 'units');
    }

    public function test_store_composite_part_bulk_maker_csv_export_and_settings_crud(): void
    {
        $part15 = Part::where('part_code', '15')->firstOrFail();
        $part9 = Part::where('part_code', '9')->firstOrFail();
        $part4 = Part::where('part_code', '4')->firstOrFail();

        $makerA = Maker::create(['name' => 'Maker Satu']);
        $makerB = Maker::create(['name' => 'Maker Dua']);

        // 1. Tambah unit part gabungan baru melalui form web
        $this->post('/part-units', [
            'part_id' => $part15->id,
            'serial_number' => 'MANUAL-15-01',
            'maker_id' => $makerA->id,
            'component_makers' => [
                $part9->id => $makerB->id,
                $part4->id => $makerA->id,
            ],
        ])->assertRedirect('/');

        $unit = PartUnit::where('serial_number', 'MANUAL-15-01')->firstOrFail();
        $this->assertDatabaseHas('part_unit_components', [
            'part_unit_id' => $unit->id,
            'component_part_id' => $part9->id,
            'maker_id' => $makerB->id,
        ]);

        // 2. Isi Maker Massal UI + Export CSV + Upload CSV Maker
        $part1 = Part::where('part_code', '1')->firstOrFail();
        $u1 = PartUnit::create([
            'part_id' => $part1->id,
            'serial_number' => 'BULK-1-01',
            'status' => PartUnit::STATUS_TERSEDIA,
        ]);

        $this->post('/part-units/bulk-maker', [
            'unit_ids' => [$u1->id],
            'maker_id' => $makerB->id,
        ])->assertRedirect();

        $this->assertSame($makerB->id, $u1->fresh()->maker_id);

        $exportResponse = $this->get('/export-csv');
        $exportResponse->assertOk();
        $csvOutput = $exportResponse->streamedContent();
        $this->assertStringContainsString('MANUAL-15-01', $csvOutput);
        $this->assertStringContainsString('BULK-1-01', $csvOutput);

        $uEmpty = PartUnit::create([
            'part_id' => $part1->id,
            'serial_number' => 'CSV-1-01',
            'status' => PartUnit::STATUS_TERSEDIA,
        ]);
        $uploadFile = UploadedFile::fake()->createWithContent(
            'makers.csv',
            "part_code,serial_number,maker_name\n1,CSV-1-01,Maker Satu\n"
        );
        $this->post('/maker-csv/import', [
            'csv_file' => $uploadFile,
            'only_empty_maker' => '1',
        ])->assertRedirect();
        $this->assertSame($makerA->id, $uEmpty->fresh()->maker_id);

        // 3. Pengaturan: Tambah Produk S01, Buat API Token, Cabut Token, Tambah Maker & Part
        $this->get('/pengaturan')->assertOk();

        $this->post('/pengaturan/makers', ['name' => 'Maker Baru', 'notes' => 'Area B'])
            ->assertRedirect('/pengaturan');
        $this->assertDatabaseHas('makers', ['name' => 'Maker Baru']);

        $this->post('/pengaturan/products', ['code' => 'S01', 'name' => 'Produk S01'])
            ->assertRedirect('/pengaturan');
        $s01 = Product::where('code', 'S01')->firstOrFail();

        $tokenRes = $this->post("/pengaturan/products/{$s01->id}/tokens", ['token_name' => 'assy-s01']);
        $tokenRes->assertRedirect('/pengaturan')->assertSessionHas('new_token_plain');

        $tokenId = $s01->tokens()->firstOrFail()->id;
        $this->delete("/pengaturan/products/{$s01->id}/tokens/{$tokenId}")
            ->assertRedirect('/pengaturan');
        $this->assertSame(0, $s01->tokens()->count());

        $this->post('/pengaturan/parts', [
            'part_code' => '20',
            'name' => 'Frame 20',
            'role' => 'main',
            'is_composite' => '1',
            'component_ids' => [$part9->id],
        ])->assertRedirect('/pengaturan');

        $part20 = Part::where('part_code', '20')->firstOrFail();
        $this->assertDatabaseHas('part_compositions', [
            'parent_part_id' => $part20->id,
            'component_part_id' => $part9->id,
        ]);
    }
}
