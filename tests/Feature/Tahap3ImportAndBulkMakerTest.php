<?php

namespace Tests\Feature;

use App\Models\Maker;
use App\Models\Part;
use App\Models\PartUnit;
use App\Models\Product;
use App\Services\BulkMakerService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class Tahap3ImportAndBulkMakerTest extends TestCase
{
    use RefreshDatabase;

    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->tempDir = storage_path('framework/testing/tahap3_' . uniqid());
        File::ensureDirectoryExists($this->tempDir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->tempDir);
        parent::tearDown();
    }

    public function test_import_initial_p9_chunks_500_sets_product_p9_applies_set_code_and_preserves_existing_maker(): void
    {
        $stocksPath = $this->tempDir . DIRECTORY_SEPARATOR . 'master_stocks.csv';
        $assembliesPath = $this->tempDir . DIRECTORY_SEPARATOR . 'assemblies.csv';

        $fh = fopen($stocksPath, 'w');
        fputcsv($fh, ['part_type', 'sn', 'status', 'updated_at']);
        for ($i = 1; $i <= 520; $i++) {
            fputcsv($fh, ['1', sprintf('SN-P1-%04d', $i), 'Tersedia', '2026-12-01 08:00:00']);
        }
        fputcsv($fh, ['12', 'SN-P12-0001', 'Done', '2026-12-01 09:00:00']);
        fputcsv($fh, ['15', 'SN-P15-0001', 'Done', '2026-12-01 09:00:00']);
        fputcsv($fh, ['1', 'SN-P1-DECLINED', 'Hold', '2026-12-01 09:00:00']);
        fclose($fh);

        $afh = fopen($assembliesPath, 'w');
        fputcsv($afh, ['primary_sn', 'part15_sn', 'part12_sn', 'part1_sn', 'assy_status', 'is_declined', 'is_reregistered', 'updated_at']);
        fputcsv($afh, ['SN-P15-0001', 'SN-P15-0001', 'SN-P12-0001', 'SN-P1-0001', 'Done', '0', '0', '2026-12-01 10:00:00']);
        fputcsv($afh, ['SN-P15-BAD', 'SN-P15-BAD', 'SN-P12-BAD', 'SN-P1-DECLINED', 'Decline', '1', '0', '2026-12-01 10:00:00']);
        fclose($afh);

        $this->artisan('gudang:import-initial-p9', [
            '--stocks' => $stocksPath,
            '--assemblies' => $assembliesPath,
        ])->assertExitCode(0);

        $p9 = Product::where('code', 'P9')->firstOrFail();

        $this->assertSame(523, PartUnit::count());
        $this->assertSame(523, PartUnit::where('allocated_product_id', $p9->id)->count());
        $this->assertSame(523, PartUnit::whereNull('maker_id')->count());

        $part1 = PartUnit::where('serial_number', 'SN-P1-0001')->firstOrFail();
        $part12 = PartUnit::where('serial_number', 'SN-P12-0001')->firstOrFail();
        $part15 = PartUnit::where('serial_number', 'SN-P15-0001')->firstOrFail();
        $declined = PartUnit::where('serial_number', 'SN-P1-DECLINED')->firstOrFail();

        $this->assertSame('SN-P15-0001', $part1->set_code);
        $this->assertSame('SN-P15-0001', $part12->set_code);
        $this->assertSame('SN-P15-0001', $part15->set_code);
        $this->assertNull($declined->set_code);

        // Isi maker lalu jalankan ulang import: maker_id tidak boleh tertimpa null
        $maker = Maker::create(['name' => 'PT Maju Jaya']);
        $part1->update(['maker_id' => $maker->id]);

        $this->artisan('gudang:import-initial-p9', [
            '--stocks' => $stocksPath,
            '--assemblies' => $assembliesPath,
        ])->assertExitCode(0);

        $this->assertSame($maker->id, $part1->fresh()->maker_id);
    }

    public function test_bulk_maker_ui_and_csv_download_upload_with_composite_components(): void
    {
        $part1 = Part::where('part_code', '1')->firstOrFail();
        $part15 = Part::where('part_code', '15')->firstOrFail();
        $part9 = Part::where('part_code', '9')->firstOrFail();
        $part4 = Part::where('part_code', '4')->firstOrFail();

        $makerA = Maker::create(['name' => 'Maker Alpha']);
        $makerB = Maker::create(['name' => 'Maker Beta']);
        $makerC = Maker::create(['name' => 'Maker Gamma']);

        $u1 = PartUnit::create([
            'part_id' => $part1->id,
            'serial_number' => 'U-P1-01',
            'status' => PartUnit::STATUS_TERSEDIA,
        ]);
        $u15 = PartUnit::create([
            'part_id' => $part15->id,
            'serial_number' => 'U-P15-01',
            'status' => PartUnit::STATUS_TERSEDIA,
        ]);

        /** @var BulkMakerService $bulkService */
        $bulkService = app(BulkMakerService::class);

        // 1. UI bulk assign
        $affected = $bulkService->assignBulkFromUi(
            [$u15->id],
            $makerA->id,
            [$part9->id => $makerB->id, $part4->id => $makerC->id]
        );

        $this->assertSame(1, $affected);
        $this->assertSame($makerA->id, $u15->fresh()->maker_id);
        $this->assertDatabaseHas('part_unit_components', [
            'part_unit_id' => $u15->id,
            'component_part_id' => $part9->id,
            'maker_id' => $makerB->id,
        ]);
        $this->assertDatabaseHas('part_unit_components', [
            'part_unit_id' => $u15->id,
            'component_part_id' => $part4->id,
            'maker_id' => $makerC->id,
        ]);

        // 2. Download missing maker CSV hanya mengeluarkan U-P1-01 (karena U-P15-01 sudah punya maker)
        $templatePath = $this->tempDir . DIRECTORY_SEPARATOR . 'missing.csv';
        $out = fopen($templatePath, 'w');
        $bulkService->writeMissingMakerCsv($out);
        fclose($out);

        $csvContent = file_get_contents($templatePath);
        $this->assertStringContainsString('U-P1-01', $csvContent);
        $this->assertStringNotContainsString('U-P15-01', $csvContent);

        // 3. Upload CSV untuk U-P1-01 dan buat maker baru otomatis + skip overwrite U-P15-01
        $uploadPath = $this->tempDir . DIRECTORY_SEPARATOR . 'upload.csv';
        $ufh = fopen($uploadPath, 'w');
        fputcsv($ufh, ['part_code', 'serial_number', 'maker_name', 'comp_9_maker', 'comp_4_maker']);
        fputcsv($ufh, ['1', 'U-P1-01', 'Maker Delta', '', '']);
        fputcsv($ufh, ['15', 'U-P15-01', 'Maker Baru Abaikan', 'Maker Baru Abaikan', '']);
        fclose($ufh);

        $result = $bulkService->importMakerCsv($uploadPath, onlyEmptyMaker: true, autoCreateMaker: true);

        $this->assertSame(1, $result['updated_units']);
        $this->assertSame('Maker Delta', $u1->fresh()->maker?->name);
        $this->assertSame($makerA->id, $u15->fresh()->maker_id);
    }
}
