<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        Product::updateOrCreate(
            ['code' => 'P9'],
            [
                'name' => 'Final Assy P9',
                'is_active' => true,
            ]
        );
    }
}
