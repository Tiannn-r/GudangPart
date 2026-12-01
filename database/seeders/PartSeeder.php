<?php

namespace Database\Seeders;

use App\Models\Part;
use App\Models\PartComposition;
use Illuminate\Database\Seeder;

class PartSeeder extends Seeder
{
    public function run(): void
    {
        $parts = [
            [
                'part_code' => '1',
                'name' => 'Part 1',
                'role' => Part::ROLE_MAIN,
                'is_composite' => false,
            ],
            [
                'part_code' => '12',
                'name' => 'Part 12',
                'role' => Part::ROLE_MAIN,
                'is_composite' => false,
            ],
            [
                'part_code' => '15',
                'name' => 'Part 15',
                'role' => Part::ROLE_MAIN,
                'is_composite' => true,
            ],
            [
                'part_code' => '9',
                'name' => 'Part 9',
                'role' => Part::ROLE_COMPONENT,
                'is_composite' => false,
            ],
            [
                'part_code' => '4',
                'name' => 'Part 4',
                'role' => Part::ROLE_COMPONENT,
                'is_composite' => false,
            ],
        ];

        $savedParts = [];
        foreach ($parts as $partData) {
            $savedParts[$partData['part_code']] = Part::updateOrCreate(
                ['part_code' => $partData['part_code']],
                $partData
            );
        }

        // Resep part gabungan: Part 15 tersusun dari Part 9 + Part 4
        $parentPart15 = $savedParts['15'];
        foreach (['9', '4'] as $componentCode) {
            PartComposition::updateOrCreate(
                [
                    'parent_part_id' => $parentPart15->id,
                    'component_part_id' => $savedParts[$componentCode]->id,
                ],
                [
                    'qty_required' => 1,
                ]
            );
        }
    }
}
