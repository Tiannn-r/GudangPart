<?php

namespace Database\Seeders;

use App\Models\Part;
use App\Models\PartComposition;
use App\Models\Product;
use Illuminate\Database\Seeder;

class PartSeeder extends Seeder
{
    public function run(): void
    {
        $faProducts = Product::whereIn('code', ['P9', 'S01'])->get();

        foreach ($faProducts as $product) {
            $p1 = Part::updateOrCreate(
                ['product_id' => $product->id, 'code' => '1'],
                ['name' => 'Part 1', 'role' => Part::ROLE_MAIN, 'is_composite' => false]
            );
            $p12 = Part::updateOrCreate(
                ['product_id' => $product->id, 'code' => '12'],
                ['name' => 'Part 12', 'role' => Part::ROLE_MAIN, 'is_composite' => false]
            );
            $p15 = Part::updateOrCreate(
                ['product_id' => $product->id, 'code' => '15'],
                ['name' => 'Part 15', 'role' => Part::ROLE_MAIN, 'is_composite' => true]
            );
            $p9 = Part::updateOrCreate(
                ['product_id' => $product->id, 'code' => '9'],
                ['name' => 'Part 9', 'role' => Part::ROLE_COMPONENT, 'is_composite' => false]
            );
            $p4 = Part::updateOrCreate(
                ['product_id' => $product->id, 'code' => '4'],
                ['name' => 'Part 4', 'role' => Part::ROLE_COMPONENT, 'is_composite' => false]
            );

            PartComposition::updateOrCreate(
                ['parent_part_id' => $p15->id, 'component_part_id' => $p9->id],
                ['qty_per_unit' => 1]
            );
            PartComposition::updateOrCreate(
                ['parent_part_id' => $p15->id, 'component_part_id' => $p4->id],
                ['qty_per_unit' => 1]
            );
        }

        $m01 = Product::where('code', 'M01')->first();
        if ($m01) {
            Part::updateOrCreate(
                ['product_id' => $m01->id, 'code' => '1'],
                ['name' => 'Part 1', 'role' => Part::ROLE_MAIN, 'is_composite' => false]
            );
            Part::updateOrCreate(
                ['product_id' => $m01->id, 'code' => '15'],
                ['name' => 'Part 15', 'role' => Part::ROLE_MAIN, 'is_composite' => false]
            );
        }
    }
}
