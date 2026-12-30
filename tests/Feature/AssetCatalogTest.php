<?php

use App\Models\Asset;
use App\Models\AssetUnit;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;

uses(LazilyRefreshDatabase::class);

test('catalog counts only good available physical units', function () {
    $category = Category::create([
        'name' => 'Komputer',
        'active' => true,
    ]);
    $asset = Asset::create([
        'category_id' => $category->id,
        'name' => 'PC Laboratorium',
        'active' => true,
    ]);

    AssetUnit::create([
        'asset_id' => $asset->id,
        'inventory_code' => 'PC-001',
        'qr_token' => (string) Str::uuid(),
        'condition' => 'baik',
        'status' => 'tersedia',
    ]);
    AssetUnit::create([
        'asset_id' => $asset->id,
        'inventory_code' => 'PC-002',
        'qr_token' => (string) Str::uuid(),
        'condition' => 'rusak',
        'status' => 'tersedia',
    ]);
    AssetUnit::create([
        'asset_id' => $asset->id,
        'inventory_code' => 'PC-003',
        'qr_token' => (string) Str::uuid(),
        'condition' => 'baik',
        'status' => 'dipinjam',
    ]);

    $response = $this->actingAs(User::factory()->create())
        ->get(route('assets.index'));

    $response
        ->assertOk()
        ->assertSee('PC Laboratorium')
        ->assertSee('Komputer');

    $response->assertViewHas('assets', fn ($assets) => $assets->first()->available_units_count === 1);
});

test('catalog filters by search and active category', function () {
    $visibleCategory = Category::create(['name' => 'Komputer', 'active' => true]);
    $hiddenCategory = Category::create(['name' => 'Nonaktif', 'active' => false]);

    Asset::create([
        'category_id' => $visibleCategory->id,
        'name' => 'Monitor 24 inci',
        'active' => true,
    ]);
    Asset::create([
        'category_id' => $visibleCategory->id,
        'name' => 'Keyboard USB',
        'active' => true,
    ]);
    Asset::create([
        'category_id' => $hiddenCategory->id,
        'name' => 'Monitor cadangan',
        'active' => true,
    ]);

    $this->actingAs(User::factory()->create())
        ->get(route('assets.index', ['search' => 'Monitor', 'category' => $visibleCategory->id]))
        ->assertOk()
        ->assertSee('Monitor 24 inci')
        ->assertDontSee('Keyboard USB')
        ->assertDontSee('Monitor cadangan');
});
