<?php

namespace Tests\Feature;

use App\Models\AssembledSet;
use App\Models\AssembledSetPart;
use App\Models\Maker;
use App\Models\Part;
use App\Models\PartStatusLog;
use App\Models\PartUnit;
use App\Models\Product;
use App\Models\Shift;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ApiV1SyncAndStockTest extends TestCase
{
    use RefreshDatabase;

    private Product $productP9;
    private Product $productS01;
    private string $tokenP9;
    private string $tokenS01;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->productP9 = Product::where('code', 'P9')->firstOrFail();
        $this->productS01 = Product::create([
            'code' => 'S01',
            'name' => 'Final Assy S01',
            'is_active' => true,
        ]);

        $this->tokenP9 = $this->productP9->createToken('p9-sync')->plainTextToken;
        $this->tokenS01 = $this->productS01->createToken('s01-sync')->plainTextToken;
    }

    public function test_unauthenticated_and_non_product_tokens_are_rejected(): void
    {
        $this->getJson('/api/v1/stock/available')->assertStatus(401);

        $user = User::factory()->create();
        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/stock/available')
            ->assertStatus(403);

        $this->app['auth']->forgetGuards();
        $inactiveProduct = Product::create(['code' => 'OFF', 'name' => 'Inactive', 'is_active' => false]);
        $inactiveToken = $inactiveProduct->createToken('off')->plainTextToken;

        $this->withToken($inactiveToken)
            ->getJson('/api/v1/stock/available')
            ->assertStatus(403);
    }

    public function test_sync_events_handles_part_status_set_assembled_and_part_replaced(): void
    {
        $part15 = Part::where('part_code', '15')->firstOrFail();
        $part12 = Part::where('part_code', '12')->firstOrFail();
        $part1 = Part::where('part_code', '1')->firstOrFail();

        PartUnit::create(['part_id' => $part15->id, 'serial_number' => 'SN15-001', 'status' => 'Tersedia']);
        PartUnit::create(['part_id' => $part15->id, 'serial_number' => 'SN15-002', 'status' => 'Tersedia']);
        PartUnit::create(['part_id' => $part12->id, 'serial_number' => 'SN12-001', 'status' => 'Tersedia']);
        PartUnit::create(['part_id' => $part1->id, 'serial_number' => 'SN1-001', 'status' => 'Tersedia']);

        $u1 = (string) Str::uuid();
        $u2 = (string) Str::uuid();
        $u3 = (string) Str::uuid();

        $response = $this->withToken($this->tokenP9)->postJson('/api/v1/sync/events', [
            'product_code' => 'S01', // Spoof attempt in body must be ignored; token belongs to P9
            'events' => [
                [
                    'event_uuid' => $u1,
                    'event_type' => 'part_status',
                    'occurred_at' => '2026-12-01T08:00:00+07:00',
                    'payload' => [
                        'part_code' => '15',
                        'serial_number' => 'SN15-001',
                        'status' => 'Done',
                        'is_replaced_from_assy' => false,
                        'reason' => 'Selesai dirakit',
                    ],
                ],
                [
                    'event_uuid' => $u2,
                    'event_type' => 'set_assembled',
                    'occurred_at' => '2026-12-01T08:05:00+07:00',
                    'payload' => [
                        'external_assembly_id' => 501,
                        'tray_code' => 'WH/ASSY/000010',
                        'set_number' => 1,
                        'primary_sn' => 'SN15-001',
                        'status' => 'Good',
                        'assy_test_status' => 'Good',
                        'qc_status' => 'GOOD',
                        'warehouse_receipt_status' => 'ACCEPTED',
                        'do_number' => '001/SJ/PPIC/12/2026',
                        'parts' => [
                            ['part_code' => '15', 'serial_number' => 'SN15-001'],
                            ['part_code' => '12', 'serial_number' => 'SN12-001'],
                            ['part_code' => '1', 'serial_number' => 'SN1-001'],
                        ],
                    ],
                ],
                [
                    'event_uuid' => $u3,
                    'event_type' => 'part_replaced',
                    'occurred_at' => '2026-12-01T09:00:00+07:00',
                    'payload' => [
                        'external_assembly_id' => 501,
                        'part_code' => '15',
                        'old_serial_number' => 'SN15-001',
                        'old_new_status' => 'Hold',
                        'new_serial_number' => 'SN15-002',
                        'reason' => 'Body retak',
                    ],
                ],
            ],
        ]);

        $response->assertOk()
            ->assertJson([
                'ok' => true,
                'product_code' => 'P9',
                'processed_uuids' => [$u1, $u2, $u3],
                'duplicate_uuids' => [],
                'failed' => [],
            ]);

        $set = AssembledSet::where('product_id', $this->productP9->id)
            ->where('external_assembly_id', 501)
            ->firstOrFail();

        $this->assertSame('SN15-002', $set->primary_sn);
        $this->assertSame('001/SJ/PPIC/12/2026', $set->do_number);

        $oldUnit = PartUnit::where('serial_number', 'SN15-001')->firstOrFail();
        $newUnit = PartUnit::where('serial_number', 'SN15-002')->firstOrFail();

        $this->assertSame('Hold', $oldUnit->status);
        $this->assertTrue($oldUnit->is_replaced_from_assy);
        $this->assertSame('Supplied', $newUnit->status);
        $this->assertSame($this->productP9->id, $newUnit->allocated_product_id);

        $this->assertSame(
            AssembledSetPart::LINK_REPLACED,
            AssembledSetPart::where('assembled_set_id', $set->id)->where('part_unit_id', $oldUnit->id)->value('link_status')
        );
        $this->assertSame(
            AssembledSetPart::LINK_ACTIVE,
            AssembledSetPart::where('assembled_set_id', $set->id)->where('part_unit_id', $newUnit->id)->value('link_status')
        );
    }

    public function test_sync_events_enforces_idempotency_stale_timestamp_guard_and_partial_success(): void
    {
        $part15 = Part::where('part_code', '15')->firstOrFail();
        $unit = PartUnit::create([
            'part_id' => $part15->id,
            'serial_number' => 'SN15-GUARD',
            'status' => 'Done',
            'last_event_at' => '2026-12-01 10:00:00',
        ]);

        $dupUuid = (string) Str::uuid();
        PartStatusLog::create([
            'event_uuid' => $dupUuid,
            'event_type' => 'part_status',
            'product_id' => $this->productP9->id,
            'part_unit_id' => $unit->id,
            'old_status' => 'Supplied',
            'new_status' => 'Done',
            'changed_at' => '2026-12-01 10:00:00',
        ]);

        $staleUuid = (string) Str::uuid();
        $badUuid = (string) Str::uuid();

        $response = $this->withToken($this->tokenP9)->postJson('/api/v1/sync/events', [
            'events' => [
                [
                    'event_uuid' => $dupUuid,
                    'event_type' => 'part_status',
                    'occurred_at' => '2026-12-01T10:05:00+07:00',
                    'payload' => ['part_code' => '15', 'serial_number' => 'SN15-GUARD', 'status' => 'Scrap'],
                ],
                [
                    'event_uuid' => $staleUuid,
                    'event_type' => 'part_status',
                    'occurred_at' => '2026-12-01T09:00:00+07:00', // older than 10:00:00
                    'payload' => ['part_code' => '15', 'serial_number' => 'SN15-GUARD', 'status' => 'Supplied'],
                ],
                [
                    'event_uuid' => $badUuid,
                    'event_type' => 'part_status',
                    'occurred_at' => '2026-12-01T10:10:00+07:00',
                    'payload' => ['part_code' => '999', 'serial_number' => 'X', 'status' => 'Hold'],
                ],
            ],
        ]);

        $response->assertOk()
            ->assertJson([
                'ok' => false,
                'processed_uuids' => [$staleUuid],
                'duplicate_uuids' => [$dupUuid],
            ]);

        $this->assertCount(1, $response->json('failed'));
        $this->assertSame($badUuid, $response->json('failed.0.event_uuid'));

        // Stale event & duplicate event must NOT overwrite 'Done'
        $unit->refresh();
        $this->assertSame('Done', $unit->status);
    }

    public function test_sync_events_rejects_more_than_150_events(): void
    {
        $events = [];
        for ($i = 0; $i < 151; $i++) {
            $events[] = [
                'event_uuid' => (string) Str::uuid(),
                'event_type' => 'part_status',
                'occurred_at' => now()->toIso8601String(),
                'payload' => ['part_code' => '15', 'serial_number' => "SN-{$i}", 'status' => 'Done'],
            ];
        }

        $this->withToken($this->tokenP9)
            ->postJson('/api/v1/sync/events', ['events' => $events])
            ->assertStatus(422);
    }

    public function test_stock_available_and_allocate_fifo_explicit_with_idempotency_key(): void
    {
        $part1 = Part::where('part_code', '1')->firstOrFail();
        $maker = Maker::create(['code' => 'M1', 'name' => 'Maker 1', 'category' => 'internal']);
        $shift = Shift::where('code', Shift::CODE_SHIFT_1)->firstOrFail();

        PartUnit::create([
            'part_id' => $part1->id,
            'serial_number' => 'P1-OLD',
            'maker_id' => $maker->id,
            'shift_id' => $shift->id,
            'production_date' => '2026-11-28',
            'status' => 'Tersedia',
        ]);
        PartUnit::create([
            'part_id' => $part1->id,
            'serial_number' => 'P1-MID',
            'maker_id' => $maker->id,
            'shift_id' => $shift->id,
            'production_date' => '2026-11-29',
            'status' => 'Tersedia',
        ]);
        PartUnit::create([
            'part_id' => $part1->id,
            'serial_number' => 'P1-NEW',
            'maker_id' => $maker->id,
            'shift_id' => $shift->id,
            'production_date' => '2026-11-30',
            'status' => 'Tersedia',
        ]);
        // Must NOT appear in available list
        PartUnit::create([
            'part_id' => $part1->id,
            'serial_number' => 'P1-HOLD',
            'status' => 'Hold',
        ]);

        // Missing Idempotency-Key -> 400
        $this->withToken($this->tokenP9)
            ->postJson('/api/v1/stock/allocate', ['mode' => 'fifo', 'part_code' => '1', 'qty' => 1])
            ->assertStatus(400);

        // Available shows 3 free units
        $this->withToken($this->tokenP9)
            ->getJson('/api/v1/stock/available?part_code=1&sn=P1-')
            ->assertOk()
            ->assertJsonCount(3, 'data');

        // 1. FIFO allocate qty=1 -> picks P1-OLD
        $fifoRes = $this->withToken($this->tokenP9)
            ->withHeader('Idempotency-Key', 'alloc-fifo-001')
            ->postJson('/api/v1/stock/allocate', [
                'mode' => 'fifo',
                'part_code' => '1',
                'qty' => 1,
            ]);

        $fifoRes->assertOk()
            ->assertJsonPath('allocated_count', 1)
            ->assertJsonPath('units.0.serial_number', 'P1-OLD');

        // Replay same Idempotency-Key & payload -> returns identical response without claiming P1-MID
        $this->withToken($this->tokenP9)
            ->withHeader('Idempotency-Key', 'alloc-fifo-001')
            ->postJson('/api/v1/stock/allocate', [
                'mode' => 'fifo',
                'part_code' => '1',
                'qty' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('units.0.serial_number', 'P1-OLD');

        $this->assertNull(PartUnit::where('serial_number', 'P1-MID')->value('allocated_product_id'));

        // Reusing same Idempotency-Key with different payload -> 409 Conflict
        $this->withToken($this->tokenP9)
            ->withHeader('Idempotency-Key', 'alloc-fifo-001')
            ->postJson('/api/v1/stock/allocate', [
                'mode' => 'fifo',
                'part_code' => '1',
                'qty' => 2,
            ])
            ->assertStatus(409);

        // Switch token in same PHPUnit process: clear cached guard user
        $this->app['auth']->forgetGuards();

        // 2. Explicit allocate for S01 attempting to steal P1-OLD + P1-MID -> atomic 422 rollback
        $this->withToken($this->tokenS01)
            ->withHeader('Idempotency-Key', 'alloc-exp-fail')
            ->postJson('/api/v1/stock/allocate', [
                'mode' => 'explicit',
                'part_code' => '1',
                'serial_numbers' => ['P1-OLD', 'P1-MID'],
            ])
            ->assertStatus(422)
            ->assertJsonPath('unavailable_serial_numbers.0.serial_number', 'P1-OLD');

        // Confirm P1-MID remained unallocated after rollback
        $this->assertNull(PartUnit::where('serial_number', 'P1-MID')->value('allocated_product_id'));

        // 3. Explicit allocate valid SNs for S01 -> succeeds
        $this->withToken($this->tokenS01)
            ->withHeader('Idempotency-Key', 'alloc-exp-ok')
            ->postJson('/api/v1/stock/allocate', [
                'mode' => 'explicit',
                'part_code' => '1',
                'serial_numbers' => ['P1-MID', 'P1-NEW'],
            ])
            ->assertOk()
            ->assertJsonPath('product_code', 'S01')
            ->assertJsonPath('allocated_count', 2);

        $this->assertSame(
            $this->productS01->id,
            PartUnit::where('serial_number', 'P1-MID')->value('allocated_product_id')
        );
    }
}
