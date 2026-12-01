<?php

namespace Database\Seeders;

use App\Models\Maker;
use App\Models\Part;
use App\Models\PartComposition;
use App\Models\PartStatusLog;
use App\Models\PartUnit;
use App\Models\PartUnitComponent;
use App\Models\Product;
use App\Services\PartQueryService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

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
        $s01 = Product::firstOrCreate(
            ['code' => 'S01'],
            ['name' => 'Produk S01']
        );

        $part1 = Part::where('part_code', '1')->firstOrFail();
        $part12 = Part::where('part_code', '12')->firstOrFail();
        $part15 = Part::where('part_code', '15')->firstOrFail();
        $part9 = Part::where('part_code', '9')->firstOrFail();
        $part4 = Part::where('part_code', '4')->firstOrFail();

        // Maker adalah per orang yang membuat / bertanggung jawab atas unit part
        $abdul = Maker::firstOrCreate(['name' => 'Abdul'], ['notes' => 'Pembuat Part 15']);
        $imel = Maker::firstOrCreate(['name' => 'Imel'], ['notes' => 'Pembuat Part 9']);
        $heni = Maker::firstOrCreate(['name' => 'Heni'], ['notes' => 'Pembuat Part 4']);
        $budi = Maker::firstOrCreate(['name' => 'Budi'], ['notes' => 'Pembuat Part 1 & Part 12']);

        // 1. 3 Set lengkap untuk P9 + 1 Set untuk S01
        $sets = [
            [
                'set_code' => 'P9-15-2612-001',
                'product_id' => $p9->id,
                'status_p1' => PartUnit::STATUS_DONE,
                'status_p12' => PartUnit::STATUS_DONE,
                'status_p15' => PartUnit::STATUS_DONE,
                'maker_p1' => $budi->id,
                'maker_p12' => $abdul->id,
                'maker_p15' => $abdul->id,
                'maker_p9' => $imel->id,
                'maker_p4' => $heni->id,
            ],
            [
                'set_code' => 'P9-15-2612-002',
                'product_id' => $p9->id,
                'status_p1' => 'Good',
                'status_p12' => 'Good',
                'status_p15' => 'Good',
                'maker_p1' => $abdul->id,
                'maker_p12' => $budi->id,
                'maker_p15' => $abdul->id,
                'maker_p9' => $heni->id,
                'maker_p4' => $imel->id,
            ],
            [
                'set_code' => 'P9-15-2612-003',
                'product_id' => $p9->id,
                'status_p1' => PartUnit::STATUS_HOLD,
                'status_p12' => PartUnit::STATUS_SUPPLIED,
                'status_p15' => PartUnit::STATUS_HOLD,
                'maker_p1' => $budi->id,
                'maker_p12' => null,
                'maker_p15' => $abdul->id,
                'maker_p9' => $imel->id,
                'maker_p4' => $heni->id,
            ],
            [
                'set_code' => 'S01-15-2612-001',
                'product_id' => $s01->id,
                'status_p1' => 'Good',
                'status_p12' => 'Good',
                'status_p15' => 'Good',
                'maker_p1' => $abdul->id,
                'maker_p12' => $budi->id,
                'maker_p15' => $abdul->id,
                'maker_p9' => $imel->id,
                'maker_p4' => $imel->id,
            ],
        ];

        foreach ($sets as $idx => $s) {
            $num = str_pad((string) ($idx + 1), 3, '0', STR_PAD_LEFT);
            $eventAt = now()->subHours(10 - $idx);

            $this->upsertUnit($part1->id, "P1-DMY-{$num}", $s['maker_p1'], $s['product_id'], $s['status_p1'], $s['set_code'], $eventAt);
            $this->upsertUnit($part12->id, "P12-DMY-{$num}", $s['maker_p12'], $s['product_id'], $s['status_p12'], $s['set_code'], $eventAt);
            $u15 = $this->upsertUnit($part15->id, $s['set_code'], $s['maker_p15'], $s['product_id'], $s['status_p15'], $s['set_code'], $eventAt);

            $this->upsertCompositeMakers($u15->id, $part9->id, $s['maker_p9'], $part4->id, $s['maker_p4']);
        }

        // 2. Stok Tersedia di Gudang (belum dialokasikan)
        for ($i = 1; $i <= 5; $i++) {
            $num = str_pad((string) $i, 3, '0', STR_PAD_LEFT);
            $t = now()->subDays(2)->addHours($i);

            $this->upsertUnit($part1->id, "GDG-P1-{$num}", $i % 2 === 0 ? $budi->id : $abdul->id, null, PartUnit::STATUS_TERSEDIA, null, $t);
            $this->upsertUnit($part12->id, "GDG-P12-{$num}", $i % 2 === 0 ? $abdul->id : $budi->id, null, PartUnit::STATUS_TERSEDIA, null, $t);

            $u15 = $this->upsertUnit($part15->id, "GDG-P15-{$num}", $abdul->id, null, PartUnit::STATUS_TERSEDIA, null, $t);
            $this->upsertCompositeMakers($u15->id, $part9->id, $imel->id, $part4->id, $heni->id);
        }

        // 3. Unit lama P9 tanpa Maker (untuk uji filter Belum Ada Maker, Isi Maker Massal, & CSV Maker)
        $missingMakerSamples = [
            [$part1->id, 'P9-OLD-1001', PartUnit::STATUS_TERSEDIA],
            [$part1->id, 'P9-OLD-1002', PartUnit::STATUS_SUPPLIED],
            [$part12->id, 'P9-OLD-2001', PartUnit::STATUS_DONE],
            [$part12->id, 'P9-OLD-2002', PartUnit::STATUS_HOLD],
            [$part15->id, 'P9-OLD-3001', PartUnit::STATUS_TERSEDIA],
            [$part15->id, 'P9-OLD-3002', PartUnit::STATUS_SCRAP],
        ];

        foreach ($missingMakerSamples as $i => [$partId, $sn, $status]) {
            $u = $this->upsertUnit($partId, $sn, null, $p9->id, $status, null, now()->subDays(5)->addMinutes($i * 15));
            if ($partId === $part15->id) {
                $this->upsertCompositeMakers($u->id, $part9->id, null, $part4->id, null);
            }
        }

        // 4. Contoh Part Gabungan dengan > 5 penyusun (7 penyusun) untuk uji tampilan wrap sub-row
        $rina = Maker::firstOrCreate(['name' => 'Rina'], ['notes' => 'Pembuat Sub-komponen']);
        $dedi = Maker::firstOrCreate(['name' => 'Dedi'], ['notes' => 'Pembuat Sub-komponen']);

        $part16 = Part::firstOrCreate(
            ['part_code' => '16'],
            ['name' => 'Part 16 (Multi)', 'role' => Part::ROLE_MAIN, 'is_composite' => true]
        );
        if (!$part16->is_composite) {
            $part16->update(['is_composite' => true]);
        }

        $part5 = Part::firstOrCreate(['part_code' => '5'], ['name' => 'Part 5', 'role' => Part::ROLE_COMPONENT, 'is_composite' => false]);
        $part6 = Part::firstOrCreate(['part_code' => '6'], ['name' => 'Part 6', 'role' => Part::ROLE_COMPONENT, 'is_composite' => false]);
        $part7 = Part::firstOrCreate(['part_code' => '7'], ['name' => 'Part 7', 'role' => Part::ROLE_COMPONENT, 'is_composite' => false]);
        $part8 = Part::firstOrCreate(['part_code' => '8'], ['name' => 'Part 8', 'role' => Part::ROLE_COMPONENT, 'is_composite' => false]);
        $part10 = Part::firstOrCreate(['part_code' => '10'], ['name' => 'Part 10', 'role' => Part::ROLE_COMPONENT, 'is_composite' => false]);

        $sevenComponents = [
            $part4->id => $heni->id,
            $part5->id => $budi->id,
            $part6->id => $rina->id,
            $part7->id => $dedi->id,
            $part8->id => $abdul->id,
            $part9->id => $imel->id,
            $part10->id => $rina->id,
        ];

        foreach (array_keys($sevenComponents) as $compPartId) {
            PartComposition::firstOrCreate([
                'parent_part_id' => $part16->id,
                'component_part_id' => $compPartId,
            ]);
        }

        $multiSamples = [
            ['GDG-P16-001', $abdul->id, null, PartUnit::STATUS_TERSEDIA],
            ['P9-P16-001', $abdul->id, $p9->id, PartUnit::STATUS_DONE],
            ['S01-P16-001', $budi->id, $s01->id, 'Good'],
        ];

        foreach ($multiSamples as $idx => [$sn, $mainMakerId, $prodId, $st]) {
            $u16 = $this->upsertUnit($part16->id, $sn, $mainMakerId, $prodId, $st, null, now()->addMinutes($idx + 1));
            foreach ($sevenComponents as $compPartId => $compMakerId) {
                PartUnitComponent::updateOrCreate(
                    ['part_unit_id' => $u16->id, 'component_part_id' => $compPartId],
                    ['maker_id' => $compMakerId]
                );
            }
        }

        Cache::store('file')->forget(PartQueryService::KPI_CACHE_KEY);
    }

    private function upsertUnit(
        int $partId,
        string $serialNumber,
        ?int $makerId,
        ?int $productId,
        string $status,
        ?string $setCode,
        \DateTimeInterface $eventAt
    ): PartUnit {
        $unit = PartUnit::updateOrCreate(
            ['part_id' => $partId, 'serial_number' => $serialNumber],
            [
                'maker_id' => $makerId,
                'allocated_product_id' => $productId,
                'status' => $status,
                'set_code' => $setCode,
                'last_event_at' => $eventAt,
            ]
        );

        if (!$unit->statusLogs()->exists()) {
            PartStatusLog::create([
                'event_uuid' => (string) Str::uuid(),
                'part_unit_id' => $unit->id,
                'old_status' => null,
                'new_status' => $status,
                'set_code' => $setCode,
                'changed_at' => $eventAt,
            ]);
        }

        return $unit;
    }

    private function upsertCompositeMakers(
        int $partUnitId,
        int $part9Id,
        ?int $maker9Id,
        int $part4Id,
        ?int $maker4Id
    ): void {
        PartUnitComponent::updateOrCreate(
            ['part_unit_id' => $partUnitId, 'component_part_id' => $part9Id],
            ['maker_id' => $maker9Id]
        );

        PartUnitComponent::updateOrCreate(
            ['part_unit_id' => $partUnitId, 'component_part_id' => $part4Id],
            ['maker_id' => $maker4Id]
        );
    }
}
