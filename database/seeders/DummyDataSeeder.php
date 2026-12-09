<?php

namespace Database\Seeders;

use App\Enums\PartPenanda;
use App\Enums\PartTahap;
use App\Models\Maker;
use App\Models\Part;
use App\Models\PartStatusLog;
use App\Models\PartUnit;
use App\Models\PartUnitComponent;
use App\Models\Product;
use App\Services\PartQueryService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;

class DummyDataSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            AdminUserSeeder::class,
            ProductSeeder::class,
            PartSeeder::class,
        ]);

        $p9 = Product::where('code', 'P9')->firstOrFail();
        $m01 = Product::where('code', 'M01')->firstOrFail();

        $part1 = Part::where('product_id', $p9->id)->where('code', '1')->firstOrFail();
        $part12 = Part::where('product_id', $p9->id)->where('code', '12')->firstOrFail();
        $part15 = Part::where('product_id', $p9->id)->where('code', '15')->firstOrFail();
        $part9 = Part::where('product_id', $p9->id)->where('code', '9')->firstOrFail();
        $part4 = Part::where('product_id', $p9->id)->where('code', '4')->firstOrFail();

        $m01Part1 = Part::where('product_id', $m01->id)->where('code', '1')->firstOrFail();

        $abdul = Maker::firstOrCreate(['name' => 'Abdul'], ['notes' => 'Part 15', 'is_active' => true]);
        $imel = Maker::firstOrCreate(['name' => 'Imel'], ['notes' => 'Part 9', 'is_active' => true]);
        $heni = Maker::firstOrCreate(['name' => 'Heni'], ['notes' => 'Part 4', 'is_active' => true]);
        $budi = Maker::firstOrCreate(['name' => 'Budi'], ['notes' => 'Part 1 & 12', 'is_active' => true]);

        // Set aktif P9 di berbagai tahap
        $sets = [
            [
                'set_code' => 'WH/ASSY/000001#01',
                'wo' => 'WH/WO/000101',
                'tahap' => PartTahap::Dikirim,
                'penanda' => null,
                'sn15' => 'M1104801',
                'sn12' => 'P12-9001',
                'sn1' => 'P1-9001',
            ],
            [
                'set_code' => 'WH/ASSY/000001#02',
                'wo' => 'WH/WO/000101',
                'tahap' => PartTahap::SiapKirim,
                'penanda' => null,
                'sn15' => 'M1104802',
                'sn12' => 'P12-9002',
                'sn1' => 'P1-9002',
            ],
            [
                'set_code' => 'WH/ASSY/000002#01',
                'wo' => 'WH/WO/000102',
                'tahap' => PartTahap::Receipts,
                'penanda' => null,
                'sn15' => 'M1104803',
                'sn12' => 'P12-9003',
                'sn1' => 'P1-9003',
            ],
            [
                'set_code' => 'WH/ASSY/000002#02',
                'wo' => 'WH/WO/000102',
                'tahap' => PartTahap::TF2,
                'penanda' => PartPenanda::Hold,
                'sn15' => 'M1104804',
                'sn12' => 'P12-9004',
                'sn1' => 'P1-9004',
            ],
            [
                'set_code' => 'WH/ASSY/000003#01',
                'wo' => 'WH/WO/000103',
                'tahap' => PartTahap::Dirakit,
                'penanda' => null,
                'sn15' => 'M1104805',
                'sn12' => 'P12-9005',
                'sn1' => 'P1-9005',
            ],
        ];

        $setMakerVariants = [
            [$abdul->id, $imel->id, $heni->id],
            [$budi->id, $heni->id, $imel->id],
            [$abdul->id, $budi->id, $imel->id],
            [$imel->id, $abdul->id, $budi->id],
            [$heni->id, $imel->id, $budi->id],
        ];

        foreach ($sets as $i => $s) {
            $t = now()->subHours(12 - $i);
            [$m15, $m9, $m4] = $setMakerVariants[$i % count($setMakerVariants)];
            $this->upsertUnit($p9->id, $part1->id, $s['sn1'], $budi->id, $s['set_code'], $s['wo'], $s['tahap'], $s['penanda'], $t);
            $this->upsertUnit($p9->id, $part12->id, $s['sn12'], $i % 2 === 0 ? $budi->id : null, $s['set_code'], $s['wo'], $s['tahap'], $s['penanda'], $t);
            $u15 = $this->upsertUnit($p9->id, $part15->id, $s['sn15'], $m15, $s['set_code'], $s['wo'], $s['tahap'], $s['penanda'], $t);

            PartUnitComponent::updateOrCreate(['part_unit_id' => $u15->id, 'component_part_id' => $part9->id], ['maker_id' => $m9]);
            PartUnitComponent::updateOrCreate(['part_unit_id' => $u15->id, 'component_part_id' => $part4->id], ['maker_id' => $m4]);
        }

        // Unit Di Tray & Tersedia (termasuk tanpa maker)
        $this->upsertUnit($p9->id, $part1->id, 'P1-TRAY-01', $budi->id, null, 'WH/WO/000104', PartTahap::DiTray, null, now()->subHours(2));
        $this->upsertUnit($p9->id, $part12->id, 'P12-TRAY-01', null, null, 'WH/WO/000104', PartTahap::DiTray, null, now()->subHours(2));
        $this->upsertUnit($p9->id, $part15->id, 'M1104806', $abdul->id, null, null, PartTahap::Tersedia, null, now()->subDays(1));
        $this->upsertUnit($p9->id, $part1->id, 'P1-HOLD-01', null, null, null, PartTahap::Tersedia, PartPenanda::Hold, now()->subDays(1));
        $this->upsertUnit($p9->id, $part12->id, 'P12-SCRAP-01', null, null, null, PartTahap::Tersedia, PartPenanda::Scrap, now()->subDays(2));

        // Sample manual_api M01
        $this->upsertUnit($m01->id, $m01Part1->id, 'M01-0001', $budi->id, null, 'WO-M01-01', PartTahap::Tersedia, null, now()->subHours(3));

        Cache::store('file')->forget(PartQueryService::KPI_CACHE_PREFIX . 'all');
        Cache::store('file')->forget(PartQueryService::KPI_CACHE_PREFIX . $p9->id);
        Cache::store('file')->forget(PartQueryService::KPI_CACHE_PREFIX . $m01->id);
    }

    private function upsertUnit(
        int $productId,
        int $partId,
        string $sn,
        ?int $makerId,
        ?string $setCode,
        ?string $woNumber,
        PartTahap $tahap,
        ?PartPenanda $penanda,
        \DateTimeInterface $occurredAt
    ): PartUnit {
        $unit = PartUnit::updateOrCreate(
            ['product_id' => $productId, 'part_id' => $partId, 'sn' => strtoupper($sn)],
            [
                'maker_id' => $makerId,
                'set_code' => $setCode,
                'wo_number' => $woNumber,
                'tahap' => $tahap,
                'penanda' => $penanda,
                'last_event_at' => $occurredAt,
            ]
        );

        if (!$unit->statusLogs()->exists()) {
            PartStatusLog::create([
                'part_unit_id' => $unit->id,
                'tahap' => $tahap,
                'penanda' => $penanda,
                'set_code' => $setCode,
                'wo_number' => $woNumber,
                'occurred_at' => $occurredAt,
                'source' => 'admin',
            ]);
        }

        return $unit;
    }
}
