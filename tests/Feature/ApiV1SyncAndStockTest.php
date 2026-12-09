<?php

namespace Tests\Feature;

use App\Enums\PartTahap;
use App\Models\Maker;
use App\Models\Part;
use App\Models\PartUnit;
use App\Models\Product;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ApiV1SyncAndStockTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_fa_pull_product_rejects_sync_batch_and_allocate_with_409_but_allows_available_read(): void
    {
        $p9 = Product::where('code', 'P9')->firstOrFail();
        $tokenP9 = $p9->createToken('p9-client')->plainTextToken;

        $part1 = Part::where('product_id', $p9->id)->where('code', '1')->firstOrFail();
        PartUnit::create([
            'product_id' => $p9->id,
            'part_id' => $part1->id,
            'sn' => 'P9-SN-01',
            'tahap' => PartTahap::Tersedia,
        ]);

        // GET /stock/available allowed
        $this->withToken($tokenP9)
            ->getJson('/api/v1/stock/available')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // POST /sync/batch -> 409 Conflict
        $this->withToken($tokenP9)
            ->postJson('/api/v1/sync/batch', [
                'events' => [[
                    'event_uuid' => (string) Str::uuid(),
                    'part_code' => '1',
                    'sn' => 'P9-SN-01',
                    'tahap' => 'Dirakit',
                    'occurred_at' => now()->toIso8601String(),
                ]],
            ])
            ->assertStatus(409);

        // POST /stock/allocate -> 409 Conflict
        $this->withToken($tokenP9)
            ->withHeader('Idempotency-Key', 'req-1')
            ->postJson('/api/v1/stock/allocate', [
                'mode' => 'fifo',
                'part_code' => '1',
                'qty' => 1,
            ])
            ->assertStatus(409);
    }

    public function test_manual_api_product_supports_sync_batch_idempotency_and_stock_allocate(): void
    {
        $m01 = Product::where('code', 'M01')->firstOrFail();
        $tokenM01 = $m01->createToken('m01-client')->plainTextToken;
        $part1 = Part::where('product_id', $m01->id)->where('code', '1')->firstOrFail();
        $maker = Maker::create(['name' => 'Budi']);

        $uuid1 = (string) Str::uuid();
        $uuidOld = (string) Str::uuid();

        $this->withToken($tokenM01)
            ->postJson('/api/v1/sync/batch', [
                'events' => [
                    [
                        'event_uuid' => $uuid1,
                        'part_code' => '1',
                        'sn' => 'm01-sn-01',
                        'tahap' => 'Tersedia',
                        'occurred_at' => '2026-12-01 10:00:00',
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('processed_uuids', [$uuid1]);

        // Duplicate event_uuid -> duplicate_uuids
        $this->withToken($tokenM01)
            ->postJson('/api/v1/sync/batch', [
                'events' => [
                    [
                        'event_uuid' => $uuid1,
                        'part_code' => '1',
                        'sn' => 'm01-sn-01',
                        'tahap' => 'Dikirim',
                        'occurred_at' => '2026-12-01 11:00:00',
                    ],
                    [
                        'event_uuid' => $uuidOld,
                        'part_code' => '1',
                        'sn' => 'm01-sn-01',
                        'tahap' => 'Hold',
                        'occurred_at' => '2026-12-01 09:00:00', // older than 10:00 -> ignored
                    ],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('duplicate_uuids', [$uuid1]);

        $unit = PartUnit::where('product_id', $m01->id)->where('sn', 'M01-SN-01')->firstOrFail();
        $this->assertSame(PartTahap::Tersedia, $unit->tahap);
        $unit->update(['maker_id' => $maker->id]);

        // FIFO allocation + Idempotency-Key
        $this->withToken($tokenM01)
            ->withHeader('Idempotency-Key', 'alloc-01')
            ->postJson('/api/v1/stock/allocate', [
                'mode' => 'fifo',
                'part_code' => '1',
                'qty' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('allocated_count', 1);

        $this->assertSame(PartTahap::DiTray, $unit->fresh()->tahap);

        // Same key + different payload -> 409
        $this->withToken($tokenM01)
            ->withHeader('Idempotency-Key', 'alloc-01')
            ->postJson('/api/v1/stock/allocate', [
                'mode' => 'fifo',
                'part_code' => '1',
                'qty' => 2,
            ])
            ->assertStatus(409);
    }
}
