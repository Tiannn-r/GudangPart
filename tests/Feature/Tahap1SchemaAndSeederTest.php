<?php

namespace Tests\Feature;

use App\Models\Maker;
use App\Models\Part;
use App\Models\PartStatusLog;
use App\Models\PartUnit;
use App\Models\PartUnitComponent;
use App\Models\Product;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class Tahap1SchemaAndSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_config_uses_innodb(): void
    {
        $this->assertSame('InnoDB', config('database.connections.mysql.engine'));
        $this->assertSame('InnoDB', config('database.connections.mariadb.engine'));
    }

    public function test_seven_core_tables_and_required_indexes_exist_without_production_tables(): void
    {
        $coreTables = [
            'makers',
            'products',
            'parts',
            'part_compositions',
            'part_units',
            'part_unit_components',
            'part_status_logs',
            'personal_access_tokens',
        ];

        foreach ($coreTables as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing table {$table}");
        }

        foreach (['shifts', 'incoming_batches', 'assembled_sets', 'assembled_set_parts'] as $forbidden) {
            $this->assertFalse(Schema::hasTable($forbidden), "Table {$forbidden} should not exist");
        }

        // Index wajib part_units
        $this->assertTrue(Schema::hasIndex('part_units', ['part_id', 'serial_number']));
        $this->assertTrue(Schema::hasIndex('part_units', ['serial_number']));
        $this->assertTrue(Schema::hasIndex('part_units', ['set_code']));
        $this->assertTrue(Schema::hasIndex('part_units', ['maker_id', 'status', 'allocated_product_id']));
        $this->assertTrue(Schema::hasIndex('part_units', ['allocated_product_id', 'part_id', 'status']));

        // Index wajib part_unit_components
        $this->assertTrue(Schema::hasIndex('part_unit_components', ['part_unit_id', 'component_part_id']));
        $this->assertTrue(Schema::hasIndex('part_unit_components', ['maker_id', 'component_part_id']));

        // Index wajib part_status_logs & part_compositions
        $this->assertTrue(Schema::hasIndex('part_status_logs', ['event_uuid']));
        $this->assertTrue(Schema::hasIndex('part_compositions', ['parent_part_id', 'component_part_id']));
    }

    public function test_seeders_populate_product_p9_and_composite_recipe_idempotently(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class); // idempotent

        $p9 = Product::where('code', 'P9')->first();
        $this->assertNotNull($p9);
        $token = $p9->createToken('p9-sync');
        $this->assertNotEmpty($token->plainTextToken);

        $this->assertSame(5, Part::count());
        $part15 = Part::where('part_code', '15')->with('componentParts')->firstOrFail();
        $this->assertSame(Part::ROLE_MAIN, $part15->role);
        $this->assertTrue($part15->is_composite);
        $this->assertEqualsCanonicalizing(
            ['9', '4'],
            $part15->componentParts->pluck('part_code')->all()
        );
    }

    public function test_model_relationships_for_units_composite_makers_set_code_and_logs(): void
    {
        $this->seed(DatabaseSeeder::class);

        $makerA = Maker::create(['name' => 'Maker Internal A', 'notes' => 'Workshop 1']);
        $makerB = Maker::create(['name' => 'Vendor B', 'notes' => 'Subkomponen']);

        $p9 = Product::where('code', 'P9')->firstOrFail();
        $part1 = Part::where('part_code', '1')->firstOrFail();
        $part12 = Part::where('part_code', '12')->firstOrFail();
        $part15 = Part::where('part_code', '15')->firstOrFail();
        $part9 = Part::where('part_code', '9')->firstOrFail();
        $part4 = Part::where('part_code', '4')->firstOrFail();

        $setCode = 'P15-SET-001';

        $unit15 = PartUnit::create([
            'part_id' => $part15->id,
            'serial_number' => 'P15-SET-001',
            'maker_id' => $makerA->id,
            'allocated_product_id' => $p9->id,
            'status' => PartUnit::STATUS_DONE,
            'set_code' => $setCode,
            'last_event_at' => now(),
        ]);

        PartUnit::create([
            'part_id' => $part12->id,
            'serial_number' => 'P12-001',
            'maker_id' => $makerA->id,
            'allocated_product_id' => $p9->id,
            'status' => PartUnit::STATUS_DONE,
            'set_code' => $setCode,
        ]);

        PartUnit::create([
            'part_id' => $part1->id,
            'serial_number' => 'P1-001',
            'maker_id' => null, // data lama P9 bisa masuk tanpa maker dulu
            'allocated_product_id' => $p9->id,
            'status' => PartUnit::STATUS_DONE,
            'set_code' => $setCode,
        ]);

        PartUnitComponent::create([
            'part_unit_id' => $unit15->id,
            'component_part_id' => $part9->id,
            'maker_id' => $makerB->id,
        ]);
        PartUnitComponent::create([
            'part_unit_id' => $unit15->id,
            'component_part_id' => $part4->id,
            'maker_id' => $makerA->id,
        ]);

        PartStatusLog::create([
            'event_uuid' => (string) Str::uuid(),
            'part_unit_id' => $unit15->id,
            'old_status' => PartUnit::STATUS_SUPPLIED,
            'new_status' => PartUnit::STATUS_DONE,
            'set_code' => $setCode,
            'changed_at' => now(),
        ]);

        $this->assertCount(2, $unit15->components);
        $this->assertCount(1, $unit15->statusLogs);
        $this->assertSame('Vendor B', $unit15->components->firstWhere('component_part_id', $part9->id)->maker->name);
        $this->assertCount(3, PartUnit::where('set_code', $setCode)->get());
        $this->assertCount(3, $p9->partUnits);
    }
}
