<?php

use App\Models\Asset;
use App\Models\AssetUnit;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;

uses(LazilyRefreshDatabase::class);

test('administrator can print one or more labels with QR images and human-readable unit codes', function () {
    $admin = User::factory()->admin()->create();
    $category = Category::create(['name' => 'Perangkat']);
    $asset = Asset::create(['category_id' => $category->id, 'name' => 'PC Laboratorium']);
    $firstUnit = AssetUnit::create([
        'asset_id' => $asset->id,
        'inventory_code' => 'PC-001',
        'qr_token' => (string) Str::uuid(),
        'condition' => 'baik',
        'status' => 'tersedia',
    ]);
    $secondUnit = AssetUnit::create([
        'asset_id' => $asset->id,
        'inventory_code' => 'PC-002',
        'qr_token' => (string) Str::uuid(),
        'condition' => 'baik',
        'status' => 'tersedia',
    ]);

    $response = $this->actingAs($admin)
        ->get(route('admin.qr-labels.print', ['unit_ids' => [$firstUnit->id, $secondUnit->id]]));

    $response->assertOk()
        ->assertSee('PC-001')
        ->assertSee('PC-002')
        ->assertSee('PC Laboratorium')
        ->assertSee('data:image/svg+xml;base64,')
        ->assertDontSee($firstUnit->qr_token)
        ->assertDontSee($secondUnit->qr_token)
        ->assertViewHas('labels', fn ($labels) => $labels->count() === 2
            && $labels->every(fn (array $label) => str_starts_with($label['qrDataUri'], 'data:image/svg+xml;base64,')));
});

test('non-administrators cannot view or print QR labels', function () {
    $petugas = User::factory()->petugas()->create();

    $this->actingAs($petugas)
        ->get(route('admin.qr-labels.index'))
        ->assertForbidden();

    $this->get(route('admin.qr-labels.print', ['unit_ids' => [1]]))
        ->assertForbidden();
});

test('printing QR labels requires a valid unit selection', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get(route('admin.qr-labels.print'))
        ->assertSessionHasErrors('unit_ids');

    $this->get(route('admin.qr-labels.print', ['unit_ids' => [999999]]))
        ->assertSessionHasErrors('unit_ids.0');
});
