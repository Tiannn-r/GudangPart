<?php

namespace Tests\Feature;

use App\Models\AssembledSet;
use App\Models\AssembledSetPart;
use App\Models\IncomingBatch;
use App\Models\Maker;
use App\Models\Part;
use App\Models\PartStatusLog;
use App\Models\PartUnit;
use App\Models\PartUnitComponent;
use App\Models\Product;
use App\Models\Shift;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class Tahap1SchemaAndSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_config_uses_innodb_and_asia_jakarta_timezone(): void
    {
        $this->assertSame('InnoDB', config('database.connections.mysql.engine'));
        $this->assertSame('InnoDB', config('database.connections.mariadb.engine'));
        $this->assertSame('Asia/Jakarta', config('app.timezone'));
    }

    public function test_all_required_tables_and_indexes_exist(): void
    {
        $tables = [
            'makers',
            'products',
            'shifts',
            'parts',
            'part_compositions',
            'incoming_batches',
            'part_units',
            'part_unit_components',
            'assembled_sets',
            'assembled_set_parts',
            'part_status_logs',
            'personal_access_tokens',
        ];

        foreach ($tables as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing table {$table}");
        }

        $this->assertTrue(Schema::hasIndex('part_units', ['part_id', 'serial_number']));
        $this->assertTrue(Schema::hasIndex('assembled_sets', ['product_id', 'external_assembly_id']));
        $this->assertTrue(Schema::hasIndex('part_status_logs', ['event_uuid']));
    }

    public function test_seeders_populate_shifts_product_p9_and_composite_parts_idempotently(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class); // idempotent check

        $this->assertSame(3, Shift::count());
        $this->assertTrue(Shift::where('code', Shift::CODE_SHIFT_3)->value('crosses_midnight'));

        $p9 = Product::where('code', 'P9')->first();
        $this->assertNotNull($p9);
        $token = $p9->createToken('p9-sync-client');
        $this->assertNotEmpty($token->plainTextToken);

        $this->assertSame(5, Part::count());
        $part15 = Part::where('part_code', '15')->with('componentParts')->first();
        $this->assertNotNull($part15);
        $this->assertTrue($part15->is_composite);
        $this->assertEqualsCanonicalizing(
            ['9', '4'],
            $part15->componentParts->pluck('part_code')->all()
        );
    }

    public function test_model_relationships_for_composite_parts_sets_and_rework_history(): void
    {
        $this->seed(DatabaseSeeder::class);

        $makerMain = Maker::create([
            'code' => 'MKR-INT-01',
            'name' => 'Line Internal A',
            'category' => Maker::CATEGORY_INTERNAL,
        ]);
        $makerComp = Maker::create([
            'code' => 'MKR-EXT-01',
            'name' => 'Vendor B',
            'category' => Maker::CATEGORY_EXTERNAL,
        ]);

        $shift1 = Shift::where('code', Shift::CODE_SHIFT_1)->firstOrFail();
        $shift3 = Shift::where('code', Shift::CODE_SHIFT_3)->firstOrFail();
        $productP9 = Product::where('code', 'P9')->firstOrFail();
        $part15 = Part::where('part_code', '15')->firstOrFail();
        $part9 = Part::where('part_code', '9')->firstOrFail();
        $part4 = Part::where('part_code', '4')->firstOrFail();

        $batch = IncomingBatch::create([
            'batch_code' => 'BATCH-20261201-S1-001',
            'part_id' => $part15->id,
            'production_date' => '2026-12-01',
            'shift_id' => $shift1->id,
            'default_maker_id' => $makerMain->id,
            'created_by' => 'admin',
        ]);

        $unitOld = PartUnit::create([
            'part_id' => $part15->id,
            'serial_number' => 'P15-SN-001',
            'incoming_batch_id' => $batch->id,
            'maker_id' => $makerMain->id,
            'shift_id' => $shift1->id,
            'production_date' => '2026-12-01',
            'allocated_product_id' => $productP9->id,
            'status' => PartUnit::STATUS_HOLD,
            'is_replaced_from_assy' => true,
        ]);

        PartUnitComponent::create([
            'part_unit_id' => $unitOld->id,
            'component_part_id' => $part9->id,
            'maker_id' => $makerComp->id,
            'shift_id' => $shift3->id,
            'production_date' => '2026-11-30',
        ]);
        PartUnitComponent::create([
            'part_unit_id' => $unitOld->id,
            'component_part_id' => $part4->id,
            'maker_id' => $makerMain->id,
            'shift_id' => $shift1->id,
            'production_date' => '2026-12-01',
        ]);

        $unitNew = PartUnit::create([
            'part_id' => $part15->id,
            'serial_number' => 'P15-SN-002',
            'incoming_batch_id' => $batch->id,
            'maker_id' => $makerMain->id,
            'shift_id' => $shift1->id,
            'production_date' => '2026-12-01',
            'allocated_product_id' => $productP9->id,
            'status' => PartUnit::STATUS_DONE,
        ]);

        $set = AssembledSet::create([
            'product_id' => $productP9->id,
            'external_assembly_id' => 101,
            'tray_code' => 'WH/ASSY/000001',
            'set_number' => 1,
            'primary_sn' => 'P15-SN-002',
            'assy_status' => 'Good',
            'tf1_status' => 'Good',
            'qc_status' => 'GOOD',
            'wh_status' => 'ACCEPTED',
        ]);

        AssembledSetPart::create([
            'assembled_set_id' => $set->id,
            'part_unit_id' => $unitOld->id,
            'link_status' => AssembledSetPart::LINK_REPLACED,
            'linked_at' => now()->subHour(),
            'replaced_at' => now(),
            'replace_reason' => 'Ganti part rusak',
        ]);
        AssembledSetPart::create([
            'assembled_set_id' => $set->id,
            'part_unit_id' => $unitNew->id,
            'link_status' => AssembledSetPart::LINK_ACTIVE,
            'linked_at' => now(),
        ]);

        PartStatusLog::create([
            'event_uuid' => (string) Str::uuid(),
            'event_type' => 'part_replaced',
            'product_id' => $productP9->id,
            'part_unit_id' => $unitOld->id,
            'assembled_set_id' => $set->id,
            'old_status' => PartUnit::STATUS_SUPPLIED,
            'new_status' => PartUnit::STATUS_HOLD,
            'changed_at' => now(),
            'meta' => ['new_sn' => 'P15-SN-002'],
        ]);

        $this->assertCount(2, $unitOld->components);
        $this->assertCount(1, $set->activeParts);
        $this->assertCount(1, $set->replacedParts);
        $this->assertSame('P15-SN-002', $set->activeParts->first()->partUnit->serial_number);
        $this->assertCount(1, $makerComp->partUnitComponents);
        $this->assertCount(1, $set->statusLogs);
    }
}
