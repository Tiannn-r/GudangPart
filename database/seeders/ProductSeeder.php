<?php

namespace Database\Seeders;

use App\Enums\ProductSyncMode;
use App\Models\Product;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        $products = [
            [
                'code' => 'P9',
                'name' => 'Nanggala P9',
                'sync_mode' => ProductSyncMode::FaPull,
                'fa_connection' => 'fa_p9',
                'is_active' => true,
            ],
            [
                'code' => 'S01',
                'name' => 'Nanggala S01',
                'sync_mode' => ProductSyncMode::FaPull,
                'fa_connection' => null,
                'is_active' => true,
            ],
            [
                'code' => 'M01',
                'name' => 'Produk Manual M01',
                'sync_mode' => ProductSyncMode::ManualApi,
                'fa_connection' => null,
                'is_active' => true,
            ],
        ];

        foreach ($products as $prod) {
            Product::updateOrCreate(
                ['code' => $prod['code']],
                [
                    'name' => $prod['name'],
                    'sync_mode' => $prod['sync_mode'],
                    'fa_connection' => $prod['fa_connection'],
                    'is_active' => $prod['is_active'],
                ]
            );
        }
    }
}
