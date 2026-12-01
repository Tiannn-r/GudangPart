<?php

namespace Tests\Feature;

use App\Models\Maker;
use App\Models\Part;
use App\Models\PartUnit;
use App\Models\Product;
use App\Models\User;
use App\Services\SimpleXlsxService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;
use ZipArchive;

class PartImportExcelTest extends TestCase
{
    use RefreshDatabase;

    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->tempDir = storage_path('framework/testing/import_excel_' . uniqid());
        File::ensureDirectoryExists($this->tempDir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tempDir);
        parent::tearDown();
    }

    public function test_import_routes_require_admin_auth(): void
    {
        $this->get('/admin/import/template')->assertRedirect('/admin/login');
        $this->post('/admin/import')->assertRedirect('/admin/login');
    }

    public function test_admin_can_download_standardized_xlsx_template(): void
    {
        $admin = User::where('email', 'admin@gmail.com')->firstOrFail();
        $this->actingAs($admin);

        $response = $this->get('/admin/import/template');
        $response->assertOk();

        $downloadedPath = $this->tempDir . DIRECTORY_SEPARATOR . 'downloaded.xlsx';
        ob_start();
        $response->sendContent();
        $binary = ob_get_clean();
        file_put_contents($downloadedPath, $binary);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($downloadedPath) === true);
        $workbookXml = $zip->getFromName('xl/workbook.xml');
        $this->assertIsString($workbookXml);
        $this->assertStringContainsString('Data_Part', $workbookXml);
        $this->assertStringContainsString('Panduan_Standar', $workbookXml);
        $zip->close();

        /** @var SimpleXlsxService $xlsx */
        $xlsx = app(SimpleXlsxService::class);
        $chunks = iterator_to_array($xlsx->readChunks($downloadedPath, 50));
        $this->assertNotEmpty($chunks);

        $firstRow = $chunks[0][0]['data'];
        $this->assertArrayHasKey('part_code', $firstRow);
        $this->assertArrayHasKey('serial_number', $firstRow);
        $this->assertArrayHasKey('maker_name', $firstRow);
        $this->assertArrayHasKey('comp_9_maker', $firstRow);
        $this->assertArrayHasKey('comp_4_maker', $firstRow);
        $this->assertArrayHasKey('product_code', $firstRow);
        $this->assertArrayHasKey('status', $firstRow);
        $this->assertArrayHasKey('set_code', $firstRow);
    }

    public function test_admin_can_import_standardized_xlsx_and_csv_with_duplicate_options(): void
    {
        $admin = User::where('email', 'admin@gmail.com')->firstOrFail();
        $this->actingAs($admin);

        $xlsxPath = $this->tempDir . DIRECTORY_SEPARATOR . 'import_parts.xlsx';
        /** @var SimpleXlsxService $xlsx */
        $xlsx = app(SimpleXlsxService::class);

        $xlsx->writeXlsx($xlsxPath, [
            [
                'name' => 'Data_Part',
                'rows' => [
                    ['part_code', 'serial_number', 'maker_name', 'comp_9_maker', 'comp_4_maker', 'product_code', 'status', 'set_code'],
                    ['1', 'XLS-P1-001', 'Budi', '', '', 'Gudang', 'Tersedia', ''],
                    ['15', 'XLS-P15-001', 'Abdul', 'Imel', 'Heni', 'P9', 'Done', 'XLS-P15-001'],
                ],
            ],
        ]);

        $uploadedXlsx = new UploadedFile(
            $xlsxPath,
            'import_parts.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );

        $this->post('/admin/import', [
            'import_file' => $uploadedXlsx,
            'update_existing' => '1',
            'auto_create_maker' => '1',
        ])->assertRedirect();

        $p9 = Product::where('code', 'P9')->firstOrFail();
        $part1 = Part::where('part_code', '1')->firstOrFail();
        $part15 = Part::where('part_code', '15')->firstOrFail();
        $part9 = Part::where('part_code', '9')->firstOrFail();
        $part4 = Part::where('part_code', '4')->firstOrFail();

        $u1 = PartUnit::where('part_id', $part1->id)->where('serial_number', 'XLS-P1-001')->firstOrFail();
        $this->assertNull($u1->allocated_product_id);
        $this->assertSame('Tersedia', $u1->status);
        $this->assertSame('Budi', $u1->maker?->name);

        $u15 = PartUnit::where('part_id', $part15->id)->where('serial_number', 'XLS-P15-001')->firstOrFail();
        $this->assertSame($p9->id, $u15->allocated_product_id);
        $this->assertSame('Done', $u15->status);
        $this->assertSame('XLS-P15-001', $u15->set_code);
        $this->assertSame('Abdul', $u15->maker?->name);

        $imel = Maker::where('name', 'Imel')->firstOrFail();
        $heni = Maker::where('name', 'Heni')->firstOrFail();
        $this->assertDatabaseHas('part_unit_components', [
            'part_unit_id' => $u15->id,
            'component_part_id' => $part9->id,
            'maker_id' => $imel->id,
        ]);
        $this->assertDatabaseHas('part_unit_components', [
            'part_unit_id' => $u15->id,
            'component_part_id' => $part4->id,
            'maker_id' => $heni->id,
        ]);

        // Upload CSV dengan update_existing = 0 (lewati XLS-P1-001, tambah CSV-P12-001)
        $csvFile = UploadedFile::fake()->createWithContent(
            'parts.csv',
            "part_code,serial_number,maker_name,product_code,status\n1,XLS-P1-001,Budi,P9,Hold\n12,CSV-P12-001,Abdul,Gudang,Tersedia\n"
        );

        $this->post('/admin/import', [
            'import_file' => $csvFile,
            'update_existing' => '0',
            'auto_create_maker' => '1',
        ])->assertRedirect();

        $this->assertSame('Tersedia', $u1->fresh()->status);
        $this->assertDatabaseHas('part_units', [
            'serial_number' => 'CSV-P12-001',
            'status' => 'Tersedia',
        ]);
    }
}
