<?php

namespace Tests\Feature;

use App\Models\AssembledSet;
use App\Models\AssembledSetPart;
use App\Models\Maker;
use App\Models\Part;
use App\Models\PartUnit;
use App\Models\PartUnitComponent;
use App\Models\Product;
use App\Models\Shift;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class Tahap3ImportAndBulkMakerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_import_initial_p9_command_chunks_500_and_preserves_existing_makers_on_rerun(): void
    {
        $tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'p9_import_test_' . uniqid();
        mkdir($tempDir, 0777, true);

        // 1. master_stocks.csv with 520 rows (> 500 chunk boundary)
        $stocksHandle = fopen($tempDir . '/master_stocks.csv', 'wb');
        fputcsv($stocksHandle, ['id', 'part_code', 'serial_number', 'status', 'is_replaced_from_assy', 'reason', 'updated_at']);
        for ($i = 1; $i <= 518; $i++) {
            fputcsv($stocksHandle, [$i, '15', "SN15-{$i}", $i === 1 ? 'Hold' : 'Done', $i === 1 ? 1 : 0, $i === 1 ? 'Rusak' : '', '2026-12-01 08:00:00']);
        }
        fputcsv($stocksHandle, [519, '12', 'SN12-1', 'Done', 0, '', '2026-12-01 08:00:00']);
        fputcsv($stocksHandle, [520, '1', 'SN1-1', 'Done', 0, '', '2026-12-01 08:00:00']);
        fclose($stocksHandle);

        // 2. assemblies.csv
        $assyHandle = fopen($tempDir . '/assemblies.csv', 'wb');
        fputcsv($assyHandle, [
            'external_assembly_id', 'tray_code', 'set_number', 'primary_sn',
            'part15_sn', 'part12_sn', 'part1_sn', 'status', 'assy_test_status',
            'qc_status', 'warehouse_receipt_status', 'do_number', 'finished_at', 'updated_at',
        ]);
        fputcsv($assyHandle, [
            9001, 'WH/ASSY/000001', 1, 'SN15-2',
            'SN15-2', 'SN12-1', 'SN1-1', 'Good', 'Good',
            'GOOD', 'ACCEPTED', '001/SJ/PPIC/12/2026', '2026-12-01 09:00:00', '2026-12-01 09:30:00',
        ]);
        fclose($assyHandle);

        // 3. part_replacement_requests.csv
        $replHandle = fopen($tempDir . '/part_replacement_requests.csv', 'wb');
        fputcsv($replHandle, [
            'request_id', 'external_assembly_id', 'part_code',
            'old_serial_number', 'old_new_status', 'new_serial_number', 'reason', 'verified_at',
        ]);
        fputcsv($replHandle, [
            77, 9001, '15', 'SN15-1', 'Hold', 'SN15-2', 'Body penyok', '2026-12-01 08:30:00',
        ]);
        fclose($replHandle);

        try {
            $exitCode = Artisan::call('gudang:import-initial-p9', ['--dir' => $tempDir]);
            $this->assertSame(0, $exitCode);

            $p9 = Product::where('code', 'P9')->firstOrFail();
            $this->assertSame(520, PartUnit::count());
            $this->assertSame(520, PartUnit::whereNull('maker_id')->count());
            $this->assertSame(520, PartUnit::where('allocated_product_id', $p9->id)->count());

            $set = AssembledSet::where('product_id', $p9->id)->where('external_assembly_id', 9001)->firstOrFail();
            $this->assertSame('001/SJ/PPIC/12/2026', $set->do_number);
            $this->assertCount(3, $set->activeParts);
            $this->assertCount(1, $set->replacedParts);

            // Isi maker pada SN15-2 lalu jalankan ulang import -> maker_id tidak boleh ter-reset NULL
            $maker = Maker::create(['code' => 'MKR-A', 'name' => 'Maker A', 'category' => 'internal']);
            $unit2 = PartUnit::where('serial_number', 'SN15-2')->firstOrFail();
            $unit2->update(['maker_id' => $maker->id]);

            Artisan::call('gudang:import-initial-p9', ['--dir' => $tempDir]);
            $this->assertSame($maker->id, $unit2->fresh()->maker_id);
        } finally {
            foreach (glob($tempDir . '/*') as $file) {
                @unlink($file);
            }
            @rmdir($tempDir);
        }
    }

    public function test_bulk_maker_download_and_chunked_csv_upload_updates_main_and_composite_components(): void
    {
        $makerMain = Maker::create(['code' => 'MKR-15', 'name' => 'Line 15', 'category' => 'internal']);
        $maker9 = Maker::create(['code' => 'MKR-09', 'name' => 'Vendor 9', 'category' => 'external']);
        $maker4 = Maker::create(['code' => 'MKR-04', 'name' => 'Line 4', 'category' => 'internal']);

        $part15 = Part::where('part_code', '15')->firstOrFail();
        $part12 = Part::where('part_code', '12')->firstOrFail();
        $part9 = Part::where('part_code', '9')->firstOrFail();
        $part4 = Part::where('part_code', '4')->firstOrFail();
        $shift1 = Shift::where('code', Shift::CODE_SHIFT_1)->firstOrFail();
        $shift3 = Shift::where('code', Shift::CODE_SHIFT_3)->firstOrFail();

        $u15Missing = PartUnit::create(['part_id' => $part15->id, 'serial_number' => 'SN15-MISS', 'status' => 'Tersedia']);
        $u15Already = PartUnit::create(['part_id' => $part15->id, 'serial_number' => 'SN15-DONE', 'status' => 'Tersedia', 'maker_id' => $maker4->id]);
        PartUnit::create(['part_id' => $part12->id, 'serial_number' => 'SN12-MISS', 'status' => 'Tersedia']);

        // 1. Halaman index tampil bersih
        $this->get('/admin/bulk-maker')
            ->assertOk()
            ->assertSee('Bulk Update Maker');

        // 2. Download CSV filter part_code=15 hanya berisi SN15-MISS (maker_id IS NULL)
        $dlResponse = $this->get('/admin/bulk-maker/download?part_code=15');
        $dlResponse->assertOk();
        $csvContent = $dlResponse->streamedContent();
        $this->assertStringContainsString('SN15-MISS', $csvContent);
        $this->assertStringNotContainsString('SN15-DONE', $csvContent);
        $this->assertStringNotContainsString('SN12-MISS', $csvContent);
        $this->assertStringContainsString('comp_9_maker_code', $csvContent);
        $this->assertStringContainsString('comp_4_maker_code', $csvContent);

        // 3. Upload CSV dengan BOM + delimiter titik-koma (format Excel Indonesia)
        $uploadCsv = "\xEF\xBB\xBF"
            . "part_code;serial_number;maker_code;shift_code;production_date;comp_9_maker_code;comp_9_shift_code;comp_9_production_date;comp_4_maker_code;comp_4_shift_code;comp_4_production_date\n"
            . "15;SN15-MISS;MKR-15;SHIFT_1;2026-12-01;MKR-09;SHIFT_3;2026-11-30;MKR-04;;\n"
            . "15;SN15-DONE;MKR-15;SHIFT_1;2026-12-01;;;;;;\n"
            . "15;SN15-NOEXIST;MKR-15;SHIFT_1;2026-12-01;;;;;;\n";

        $file = UploadedFile::fake()->createWithContent('makers.csv', $uploadCsv);

        $uploadRes = $this->post('/admin/bulk-maker/upload', [
            'csv_file' => $file,
            'only_empty_maker' => '1',
        ]);

        $uploadRes->assertRedirect('/admin/bulk-maker');
        $summary = session('bulk_summary');

        $this->assertSame(3, $summary['processed_rows']);
        $this->assertSame(1, $summary['updated_units']);
        $this->assertSame(2, $summary['updated_components']);
        $this->assertSame(2, $summary['skipped_rows']); // SN15-DONE skipped (onlyEmpty), SN15-NOEXIST skipped (not found)

        $u15Missing->refresh();
        $this->assertSame($makerMain->id, $u15Missing->maker_id);
        $this->assertSame($shift1->id, $u15Missing->shift_id);
        $this->assertSame('2026-12-01', $u15Missing->production_date->toDateString());

        // SN15-DONE tidak tertimpa karena only_empty_maker = 1
        $this->assertSame($maker4->id, $u15Already->fresh()->maker_id);

        // Verifikasi komponen penyusun Part 9 dan Part 4 pada SN15-MISS
        $comp9 = PartUnitComponent::where('part_unit_id', $u15Missing->id)->where('component_part_id', $part9->id)->firstOrFail();
        $this->assertSame($maker9->id, $comp9->maker_id);
        $this->assertSame($shift3->id, $comp9->shift_id);
        $this->assertSame('2026-11-30', $comp9->production_date->toDateString());

        // Part 4 tanpa shift/tgl khusus mewarisi shift & tanggal utama
        $comp4 = PartUnitComponent::where('part_unit_id', $u15Missing->id)->where('component_part_id', $part4->id)->firstOrFail();
        $this->assertSame($maker4->id, $comp4->maker_id);
        $this->assertSame($shift1->id, $comp4->shift_id);
        $this->assertSame('2026-12-01', $comp4->production_date->toDateString());
    }
}
