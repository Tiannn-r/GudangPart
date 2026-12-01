<?php

namespace Tests\Feature;

use App\Models\Maker;
use App\Models\Part;
use App\Models\PartStatusLog;
use App\Models\PartUnit;
use App\Models\Product;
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
        $this->productS01 = Product::create(['code' => 'S01', 'name' => 'Final Assy S01']);

        $this->tokenP9 = $this->productP9->createToken('p9-sync')->plainTextToken;
        $this->tokenS01 = $this->productS01->createToken('s01-sync')->plainTextToken;
    }

    public function test_unauthenticated_and_user_tokens_are_rejected(): void
    {
        $this->getJson('/api/v1/stock/available')->assertStatus(401);

        $user = User::factory()->create();
        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/stock/available')
            ->assertStatus(403);
    }

    public function test_sync_batch_auto_creates_units_updates_set_code_and_handles_detach(): void
    {
        $part15 = Part::where('part_code', '15')->firstOrFail();
        PartUnit::create([
            'part_id' => $part15->id,
            'serial_number' => 'SN15-001',
            'status' => 'Tersedia',
            'last_event_at' => '2026-12-01 07:00:00',
        ]);

        $u1 = (string) Str::uuid();
        $u2 = (string) Str::uuid();
        $u3 = (string) Str::uuid();

        // 1. Masuk set SN15-001 (unit existing) & auto-create SN12-001 dengan maker_id = null
        $res = $this->withToken($this->tokenP9)->postJson('/api/v1/sync/batch', [
            'events' => [
                [
                    'event_uuid' => $u1,
                    'part_code' => '15',
                    'serial_number' => 'SN15-001',
                    'status' => 'Done',
                    'set_code' => 'SN15-001',
                    'occurred_at' => '2026-12-01T08:00:00+07:00',
                ],
                [
                    'event_uuid' => $u2,
                    'part_code' => '12',
                    'serial_number' => 'SN12-001',
                    'status' => 'Done',
                    'set_code' => 'SN15-001',
                    'occurred_at' => '2026-12-01T08:00:00+07:00',
                ],
            ],
        ]);

        $res->assertOk()->assertJson([
            'ok' => true,
            'product_code' => 'P9',
            'processed_uuids' => [$u1, $u2],
            'duplicate_uuids' => [],
            'failed' => [],
        ]);

        $unit15 = PartUnit::where('serial_number', 'SN15-001')->firstOrFail();
        $unit12 = PartUnit::where('serial_number', 'SN12-001')->firstOrFail();

        $this->assertSame('Done', $unit15->status);
        $this->assertSame('SN15-001', $unit15->set_code);
        $this->assertNull($unit12->maker_id);
        $this->assertSame($this->productP9->id, $unit12->allocated_product_id);
        $this->assertSame('SN15-001', $unit12->set_code);

        // 2. Part 12 dilepas/diganti dari set -> set_code menjadi null
        $this->withToken($this->tokenP9)->postJson('/api/v1/sync/batch', [
            'events' => [
                [
                    'event_uuid' => $u3,
                    'part_code' => '12',
                    'serial_number' => 'SN12-001',
                    'status' => 'Hold',
                    'set_code' => null,
                    'occurred_at' => '2026-12-01T09:00:00+07:00',
                ],
            ],
        ])->assertOk();

        $unit12->refresh();
        $this->assertSame('Hold', $unit12->status);
        $this->assertNull($unit12->set_code);
    }

    public function test_sync_batch_enforces_idempotency_stale_timestamp_guard_and_partial_success(): void
    {
        $part15 = Part::where('part_code', '15')->firstOrFail();
        $unit = PartUnit::create([
            'part_id' => $part15->id,
            'serial_number' => 'SN15-GUARD',
            'status' => 'Done',
            'set_code' => 'SN15-GUARD',
            'last_event_at' => '2026-12-01 10:00:00',
        ]);

        $dupUuid = (string) Str::uuid();
        PartStatusLog::create([
            'event_uuid' => $dupUuid,
            'part_unit_id' => $unit->id,
            'old_status' => 'Supplied',
            'new_status' => 'Done',
            'set_code' => 'SN15-GUARD',
            'changed_at' => '2026-12-01 10:00:00',
        ]);

        $staleUuid = (string) Str::uuid();
        $badUuid = (string) Str::uuid();

        $res = $this->withToken($this->tokenP9)->postJson('/api/v1/sync/batch', [
            'events' => [
                [
                    'event_uuid' => $dupUuid,
                    'part_code' => '15',
                    'serial_number' => 'SN15-GUARD',
                    'status' => 'Scrap',
                    'set_code' => null,
                    'occurred_at' => '2026-12-01T11:00:00+07:00',
                ],
                [
                    'event_uuid' => $staleUuid,
                    'part_code' => '15',
                    'serial_number' => 'SN15-GUARD',
                    'status' => 'Supplied',
                    'set_code' => null,
                    'occurred_at' => '2026-12-01T09:00:00+07:00', // lebih lama dari 10:00:00
                ],
                [
                    'event_uuid' => $badUuid,
                    'part_code' => '999',
                    'serial_number' => 'X',
                    'status' => 'Hold',
                    'set_code' => null,
                    'occurred_at' => '2026-12-01T11:00:00+07:00',
                ],
            ],
        ]);

        $res->assertOk()->assertJson([
            'ok' => false,
            'processed_uuids' => [$staleUuid],
            'duplicate_uuids' => [$dupUuid],
        ]);
        $this->assertCount(1, $res->json('failed'));

        $unit->refresh();
        $this->assertSame('Done', $unit->status);
        $this->assertSame('SN15-GUARD', $unit->set_code);
    }

    public function test_sync_batch_rejects_more_than_150_events(): void
    {
        $events = [];
        for ($i = 0; $i < 151; $i++) {
            $events[] = [
                'event_uuid' => (string) Str::uuid(),
                'part_code' => '1',
                'serial_number' => "SN-{$i}",
                'status' => 'Done',
                'set_code' => null,
                'occurred_at' => now()->toIso8601String(),
            ];
        }

        $this->withToken($this->tokenP9)
            ->postJson('/api/v1/sync/batch', ['events' => $events])
            ->assertStatus(422);
    }

    public function test_stock_available_and_allocate_fifo_explicit_with_idempotency(): void
    {
        $part1 = Part::where('part_code', '1')->firstOrFail();
        $maker = Maker::create(['name' => 'Maker 1']);

        PartUnit::create(['part_id' => $part1->id, 'serial_number' => 'P1-001', 'maker_id' => $maker->id, 'status' => 'Tersedia']);
        PartUnit::create(['part_id' => $part1->id, 'serial_number' => 'P1-002', 'maker_id' => $maker->id, 'status' => 'Tersedia']);
        PartUnit::create(['part_id' => $part1->id, 'serial_number' => 'P1-003', 'maker_id' => $maker->id, 'status' => 'Tersedia']);
        PartUnit::create(['part_id' => $part1->id, 'serial_number' => 'P1-HOLD', 'status' => 'Hold']);

        $this->withToken($this->tokenP9)
            ->postJson('/api/v1/stock/allocate', ['mode' => 'fifo', 'part_code' => '1', 'qty' => 1])
            ->assertStatus(400);

        $this->withToken($this->tokenP9)
            ->getJson('/api/v1/stock/available?part_code=1&sn=P1-')
            ->assertOk()
            ->assertJsonCount(3, 'data');

        // FIFO qty=1 -> mengambil P1-001
        $this->withToken($this->tokenP9)
            ->withHeader('Idempotency-Key', 'key-fifo-1')
            ->postJson('/api/v1/stock/allocate', ['mode' => 'fifo', 'part_code' => '1', 'qty' => 1])
            ->assertOk()
            ->assertJsonPath('units.0.serial_number', 'P1-001');

        // Replay key sama -> kembalikan hasil sama tanpa klaim P1-002
        $this->withToken($this->tokenP9)
            ->withHeader('Idempotency-Key', 'key-fifo-1')
            ->postJson('/api/v1/stock/allocate', ['mode' => 'fifo', 'part_code' => '1', 'qty' => 1])
            ->assertOk()
            ->assertJsonPath('units.0.serial_number', 'P1-001');
        $this->assertNull(PartUnit::where('serial_number', 'P1-002')->value('allocated_product_id'));

        // Key sama payload beda -> 409
        $this->withToken($this->tokenP9)
            ->withHeader('Idempotency-Key', 'key-fifo-1')
            ->postJson('/api/v1/stock/allocate', ['mode' => 'fifo', 'part_code' => '1', 'qty' => 2])
            ->assertStatus(409);

        $this->app['auth']->forgetGuards();

        // Explicit S01 gagal atomik jika ada SN sudah diklaim
        $this->withToken($this->tokenS01)
            ->withHeader('Idempotency-Key', 'key-exp-fail')
            ->postJson('/api/v1/stock/allocate', [
                'mode' => 'explicit',
                'part_code' => '1',
                'serial_numbers' => ['P1-001', 'P1-002'],
            ])
            ->assertStatus(422);
        $this->assertNull(PartUnit::where('serial_number', 'P1-002')->value('allocated_product_id'));

        // Explicit S01 sukses
        $this->withToken($this->tokenS01)
            ->withHeader('Idempotency-Key', 'key-exp-ok')
            ->postJson('/api/v1/stock/allocate', [
                'mode' => 'explicit',
                'part_code' => '1',
                'serial_numbers' => ['P1-002', 'P1-003'],
            ])
            ->assertOk()
            ->assertJsonPath('product_code', 'S01')
            ->assertJsonPath('allocated_count', 2);
    }
}
