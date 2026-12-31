<?php

namespace Database\Seeders;

use App\Models\Asset;
use App\Models\AssetUnit;
use App\Models\Category;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DefaultAssetsSeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            [
                'name' => 'Laptop',
                'description' => 'Laptop untuk keperluan kerja dan presentasi',
                'daily_fine_rate' => 50000,
            ],
            [
                'name' => 'Proyektor',
                'description' => 'Proyektor untuk presentasi dan rapat',
                'daily_fine_rate' => 30000,
            ],
            [
                'name' => 'Kamera',
                'description' => 'Kamera untuk dokumentasi dan video conference',
                'daily_fine_rate' => 40000,
            ],
            [
                'name' => 'Monitor',
                'description' => 'Monitor eksternal untuk workstation',
                'daily_fine_rate' => 20000,
            ],
            [
                'name' => 'Aksesoris',
                'description' => 'Aksesoris pendukung seperti mouse, keyboard, headset',
                'daily_fine_rate' => 10000,
            ],
        ];

        foreach ($categories as $catData) {
            $category = Category::firstOrCreate(
                ['name' => $catData['name']],
                $catData + ['active' => true]
            );

            $asset = Asset::firstOrCreate(
                ['name' => $catData['name'].' Utama'],
                [
                    'category_id' => $category->id,
                    'description' => $catData['description'],
                    'active' => true,
                ]
            );

            AssetUnit::firstOrCreate(
                ['inventory_code' => 'INV-'.Str::upper(Str::slug($catData['name'])).'-001'],
                [
                    'asset_id' => $asset->id,
                    'qr_token' => Str::uuid(),
                    'condition' => 'baik',
                    'status' => 'tersedia',
                    'notes' => 'Unit default untuk '.$catData['name'],
                ]
            );
        }
    }
}
