<?php

namespace Tests\Feature;

use App\Enums\PartPenanda;
use App\Enums\PartTahap;
use App\Models\FaSyncAnomaly;
use App\Models\Maker;
use App\Models\Part;
use App\Models\PartUnit;
use App\Models\PartUnitComponent;
use App\Models\Product;
use App\Models\User;
use App\Services\PartQueryService;
use App\Services\SimpleXlsxService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class DirectorAndAdminWebTest extends TestCase
{
    use RefreshDatabase;

    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Cache::store('file')->flush();
        $this->tempDir = storage_path('framework/testing/web_' . uniqid());
        File::ensureDirectoryExists($this->tempDir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tempDir);
        parent::tearDown();
    }

    public function test_director_dashboard_is_readonly_renders_kpis_panel_pagination_sets_and_csv_export(): void
    {
        $p9 = Product::where('code', 'P9')->firstOrFail();
        $part15 = Part::where('product_id', $p9->id)->where('code', '15')->firstOrFail();
        $part12 = Part::where('product_id', $p9->id)->where('code', '12')->firstOrFail();
        $part9 = Part::where('product_id', $p9->id)->where('code', '9')->firstOrFail();
        $part4 = Part::where('product_id', $p9->id)->where('code', '4')->firstOrFail();

        $abdul = Maker::create(['name' => 'Abdul']);
        $imel = Maker::create(['name' => 'Imel']);
        $heni = Maker::create(['name' => 'Heni']);

        // Create 28 units of Part 15 to verify 25-row server-side pagination in side panel
        for ($i = 1; $i <= 28; $i++) {
            $sn = sprintf('M110-%03d', $i);
            $u15 = PartUnit::create([
                'product_id' => $p9->id,
                'part_id' => $part15->id,
                'sn' => $sn,
                'maker_id' => $abdul->id,
                'set_code' => $i === 1 ? 'WH/ASSY/000001#01' : null,
                'wo_number' => $i === 1 ? 'WH/WO/000101' : null,
                'tahap' => $i === 1 ? PartTahap::Dikirim : PartTahap::Tersedia,
                'penanda' => $i === 2 ? PartPenanda::Hold : null,
                'last_event_at' => now()->subMinutes($i),
            ]);

            if ($i === 1) {
                PartUnitComponent::create(['part_unit_id' => $u15->id, 'component_part_id' => $part9->id, 'maker_id' => $imel->id]);
                PartUnitComponent::create(['part_unit_id' => $u15->id, 'component_part_id' => $part4->id, 'maker_id' => $heni->id]);
            }
        }

        PartUnit::create([
            'product_id' => $p9->id,
            'part_id' => $part12->id,
            'sn' => 'P12-001',
            'set_code' => 'WH/ASSY/000001#01',
            'wo_number' => 'WH/WO/000101',
            'tahap' => PartTahap::Dikirim,
            'last_event_at' => now(),
        ]);

        // 1. Read-Only Director Dashboard (exact columns, no Tipe/Maker/Daftar Set)
        $this->get('/')
            ->assertOk()
            ->assertSee('GUDANG PART')
            ->assertSee('Produk')
            ->assertSee('Part 15')
            ->assertSee('Di tray')
            ->assertSee('TF 1')
            ->assertSee('TF 2')
            ->assertDontSee('Daftar Set')
            ->assertDontSee('Gabungan')
            ->assertDontSee('Pengaturan')
            ->assertDontSee('Import Maker');

        $this->assertTrue(Cache::store('file')->has(PartQueryService::KPI_CACHE_PREFIX . $p9->id));

        // 2. Side Panel 25-row pagination + Set sequence number
        $this->getJson("/parts/{$part15->id}/units?page=1")
            ->assertOk()
            ->assertJsonPath('pagination.per_page', 25)
            ->assertJsonPath('pagination.total', 28)
            ->assertJsonPath('units.0.set_sequence', '01')
            ->assertJsonCount(25, 'units');

        $this->getJson("/parts/{$part15->id}/units?page=2")
            ->assertOk()
            ->assertJsonCount(3, 'units');

        // 3. SN Detail + Paired Set
        $firstUnit = PartUnit::where('sn', 'M110-001')->firstOrFail();
        $this->getJson("/part-units/{$firstUnit->id}")
            ->assertOk()
            ->assertJsonPath('unit.sn', 'M110-001')
            ->assertJsonPath('unit.set_sequence', '01')
            ->assertJsonCount(2, 'paired_units');

        // 4. Export CSV
        $csv = $this->get('/export-csv?tahap=Dikirim')->assertOk()->streamedContent();
        $this->assertStringContainsString('M110-001', $csv);
        $this->assertStringNotContainsString('M110-002', $csv);
    }

    public function test_admin_auth_missing_maker_excel_export_import_and_anomalies(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin/anomali')->assertRedirect('/admin/login');
        $this->get('/admin/users')->assertRedirect('/admin/login');
        $this->get('/admin/pengaturan')->assertRedirect('/admin/login');

        $this->post('/admin/login', [
            'email' => 'admin@gmail.com',
            'password' => 'admin123',
        ])->assertRedirect('/admin/pengaturan');

        $p9 = Product::where('code', 'P9')->firstOrFail();
        $part15 = Part::where('product_id', $p9->id)->where('code', '15')->firstOrFail();
        $part9 = Part::where('product_id', $p9->id)->where('code', '9')->firstOrFail();
        $part4 = Part::where('product_id', $p9->id)->where('code', '4')->firstOrFail();

        $uMissing = PartUnit::create([
            'product_id' => $p9->id,
            'part_id' => $part15->id,
            'sn' => 'M110-MISS-1',
            'tahap' => PartTahap::Tersedia,
        ]);

        // Export missing makers (.xlsx)
        $exportRes = $this->get('/admin/maker-export');
        $exportRes->assertOk();

        // Import Makers (.xlsx) fills empty maker + components
        $xlsxPath = $this->tempDir . DIRECTORY_SEPARATOR . 'makers.xlsx';
        /** @var SimpleXlsxService $xlsx */
        $xlsx = app(SimpleXlsxService::class);
        $xlsx->writeXlsx($xlsxPath, [[
            'name' => 'Belum_Ada_Maker',
            'rows' => [
                ['Produk', 'Jenis Part', 'SN', 'Nama Maker', 'Maker Penyusun Part 9', 'Maker Penyusun Part 4'],
                ['P9', '15', 'M110-MISS-1', 'Abdul', 'Imel', 'Heni'],
            ],
        ]]);

        $this->post('/admin/maker-import', [
            'maker_file' => new UploadedFile($xlsxPath, 'makers.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
        ])->assertRedirect();

        $uMissing->refresh();
        $this->assertSame('Abdul', $uMissing->maker?->name);
        $this->assertDatabaseHas('part_unit_components', [
            'part_unit_id' => $uMissing->id,
            'component_part_id' => $part9->id,
        ]);
        $this->assertDatabaseHas('part_unit_components', [
            'part_unit_id' => $uMissing->id,
            'component_part_id' => $part4->id,
        ]);

        // Default rule: never overwrite existing maker unless allow_overwrite=1
        $xlsxOverPath = $this->tempDir . DIRECTORY_SEPARATOR . 'makers_overwrite.xlsx';
        $xlsx->writeXlsx($xlsxOverPath, [[
            'name' => 'Belum_Ada_Maker',
            'rows' => [
                ['Produk', 'Jenis Part', 'SN', 'Nama Maker'],
                ['P9', '15', 'M110-MISS-1', 'Budi'],
            ],
        ]]);

        $this->post('/admin/maker-import', [
            'maker_file' => new UploadedFile($xlsxOverPath, 'makers_overwrite.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'allow_overwrite' => '0',
        ])->assertRedirect();
        $this->assertSame('Abdul', $uMissing->fresh()->maker?->name);

        // Anomalies resolve
        $anom = FaSyncAnomaly::create([
            'product_id' => $p9->id,
            'sn' => 'ANOM-99',
            'part_type' => '1',
            'reason' => 'Unknown status',
            'source_state' => ['master_status' => 'XYZ'],
        ]);

        $this->get('/admin/anomali')->assertOk()->assertSee('ANOM-99');
        $this->post("/admin/anomali/{$anom->id}/resolve")->assertRedirect();
        $this->assertNotNull($anom->fresh()->resolved_at);

        // Admin User CRUD
        $this->post('/admin/users', [
            'name' => 'Admin Dua',
            'email' => 'admin2@gmail.com',
            'password' => 'secret123',
        ])->assertRedirect('/admin/users');
        $this->assertDatabaseHas('users', ['email' => 'admin2@gmail.com']);
    }

    public function test_admin_can_download_maker_template_and_import_apps_script_format(): void
    {
        $this->post('/admin/login', [
            'email' => 'admin@gmail.com',
            'password' => 'admin123',
        ])->assertRedirect('/admin');

        // 1. Download template Excel (.xlsx)
        $templateRes = $this->get('/admin/maker-template');
        $templateRes->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $templateRes->headers->get('content-type')
        );

        // 2. Prepare P9 Part 1 units with leading-zero SNs matching Apps Script export
        $p9 = Product::where('code', 'P9')->firstOrFail();
        $part1 = Part::where('product_id', $p9->id)->where('code', '1')->firstOrFail();

        $u006 = PartUnit::create([
            'product_id' => $p9->id,
            'part_id' => $part1->id,
            'sn' => '006',
            'tahap' => PartTahap::Tersedia,
        ]);
        $u009 = PartUnit::create([
            'product_id' => $p9->id,
            'part_id' => $part1->id,
            'sn' => '009',
            'tahap' => PartTahap::Tersedia,
        ]);
        $u011 = PartUnit::create([
            'product_id' => $p9->id,
            'part_id' => $part1->id,
            'sn' => '011',
            'tahap' => PartTahap::Tersedia,
        ]);

        // 3. Upload Apps Script Excel (.xlsx) (Timestamp, SN, Operator, Mesin, Shift, OP) with default_part_id & filter_op
        $xlsxPath = $this->tempDir . DIRECTORY_SEPARATOR . 'apps_script.xlsx';
        /** @var SimpleXlsxService $xlsx */
        $xlsx = app(SimpleXlsxService::class);
        $xlsx->writeXlsx($xlsxPath, [[
            'name' => 'Sheet1',
            'rows' => [
                ['Timestamp', 'SN', 'Operator', 'Mesin', 'Shift', 'OP'],
                ['03/12/2026 11:16:23', '006', 'Richi', 'Mesin Milling 3', 'Shift 1', 'OP 70'],
                ['03/12/2026 11:16:34', '009', 'Budi', 'Mesin Milling 3', 'Shift 1', 'OP 20'],
                ['04/12/2026 01:08:52', '011', 'Marchel', 'Mesin Milling 3', 'Shift 3', 'OP 70'],
            ],
        ]]);

        $res = $this->post('/admin/maker-import', [
            'maker_file' => new UploadedFile($xlsxPath, 'apps_script.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'default_part_id' => $part1->id,
            'filter_op' => 'op70',
        ]);
        $res->assertRedirect();
        $res->assertSessionMissing('csv_errors');

        $this->assertSame('Richi', $u006->fresh()->maker?->name);
        $this->assertSame('Marchel', $u011->fresh()->maker?->name);
        $this->assertNull($u009->fresh()->maker_id);

        // 4. Without default_part_id, missing Jenis Part reports a clear error
        $resMissing = $this->post('/admin/maker-import', [
            'maker_file' => new UploadedFile($xlsxPath, 'apps_script.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            'filter_op' => 'OP 70',
        ]);
        $resMissing->assertRedirect();
        $resMissing->assertSessionHas('csv_errors', function (array $errors): bool {
            return count($errors) === 2
                && str_contains($errors[0], 'Part Default');
        });
    }
}
