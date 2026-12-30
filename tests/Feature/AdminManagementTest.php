<?php

use App\Models\Asset;
use App\Models\AssetUnit;
use App\Models\Category;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

uses(LazilyRefreshDatabase::class);

test('only administrators can open master data management', function () {
    $this->actingAs(User::factory()->petugas()->create())
        ->get(route('admin.inventory.index'))
        ->assertForbidden();
});

test('administrator can open inventory and user management pages', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get(route('admin.inventory.index'))
        ->assertOk()
        ->assertSee('Unit fisik');

    $this->get(route('admin.users.index'))
        ->assertOk()
        ->assertSee('Tambah pengguna');
});

test('administrator can create users with a selected role and audit the change', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post(route('admin.users.store'), [
            'name' => 'Petugas Lab',
            'username' => 'petugas-lab',
            'role' => User::ROLE_PETUGAS,
            'kelompok' => 'Staf',
            'password' => 'secure-pass-123',
            'password_confirmation' => 'secure-pass-123',
        ])
        ->assertRedirect(route('admin.users.index'));

    $user = User::query()->where('username', 'petugas-lab')->firstOrFail();

    expect($user->role)->toBe(User::ROLE_PETUGAS)
        ->and($user->status)->toBe('aktif')
        ->and(Hash::check('secure-pass-123', $user->password))->toBeTrue();

    $this->assertDatabaseHas('activity_logs', [
        'actor_id' => $admin->id,
        'action' => 'user.created',
        'entity_id' => $user->id,
    ]);
});

test('administrator cannot deactivate their own account', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->patch(route('admin.users.deactivate', $admin))
        ->assertSessionHasErrors('status');

    $this->assertDatabaseHas('users', ['id' => $admin->id, 'status' => 'aktif']);
});

test('administrator can deactivate another administrator while remaining active', function () {
    $currentAdmin = User::factory()->admin()->create();
    $onlyOtherAdmin = User::factory()->admin()->create();

    $this->actingAs($currentAdmin)
        ->patch(route('admin.users.deactivate', $onlyOtherAdmin))
        ->assertRedirect(route('admin.users.index'));

    $this->assertDatabaseHas('users', ['id' => $onlyOtherAdmin->id, 'status' => 'nonaktif']);
});

test('updating a user without a new password keeps the existing password', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create(['password' => 'original-pass-123']);

    $this->actingAs($admin)
        ->patch(route('admin.users.update', $user), [
            'name' => 'Nama Baru',
            'username' => $user->username,
            'role' => User::ROLE_PEMINJAM,
            'kelompok' => '',
            'password' => '',
            'password_confirmation' => '',
        ])
        ->assertRedirect(route('admin.users.index'));

    expect(Hash::check('original-pass-123', $user->refresh()->password))->toBeTrue();
});

test('administrator can create a category asset and physical unit with a unique qr token', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post(route('admin.categories.store'), [
            'name' => 'Komputer',
            'description' => 'Perangkat laboratorium',
            'active' => '1',
        ])
        ->assertRedirect(route('admin.inventory.index'));

    $category = Category::query()->where('name', 'Komputer')->firstOrFail();

    $this->post(route('admin.assets.store'), [
        'category_id' => $category->id,
        'name' => 'PC Laboratorium',
        'description' => 'Unit untuk praktikum',
        'active' => '1',
    ])->assertRedirect(route('admin.inventory.index'));

    $asset = Asset::query()->where('name', 'PC Laboratorium')->firstOrFail();

    $this->post(route('admin.units.store'), [
        'asset_id' => $asset->id,
        'inventory_code' => 'PC-001',
        'notes' => 'Unit baru',
    ])->assertRedirect(route('admin.inventory.index'));

    $unit = AssetUnit::query()->where('inventory_code', 'PC-001')->firstOrFail();

    expect(Str::isUuid($unit->qr_token))->toBeTrue()
        ->and($unit->status)->toBe('tersedia')
        ->and($unit->condition)->toBe('baik');

    $this->actingAs(User::factory()->create())
        ->get(route('assets.index'))
        ->assertViewHas('assets', fn ($assets) => $assets->first()->available_units_count === 1);
});

test('database rejects duplicate qr tokens for physical units', function () {
    $category = Category::create(['name' => 'Perangkat']);
    $asset = Asset::create(['category_id' => $category->id, 'name' => 'Laptop']);
    $qrToken = (string) Str::uuid();

    AssetUnit::create([
        'asset_id' => $asset->id,
        'inventory_code' => 'LT-001',
        'qr_token' => $qrToken,
    ]);

    expect(fn () => AssetUnit::create([
        'asset_id' => $asset->id,
        'inventory_code' => 'LT-002',
        'qr_token' => $qrToken,
    ]))->toThrow(QueryException::class);
});

test('administrator can deactivate a category without deleting its asset records', function () {
    $admin = User::factory()->admin()->create();
    $category = Category::create(['name' => 'Perangkat', 'active' => true]);
    $asset = Asset::create(['category_id' => $category->id, 'name' => 'Keyboard']);

    $this->actingAs($admin)
        ->patch(route('admin.categories.update', $category), [
            'name' => $category->name,
            'description' => '',
            'active' => '0',
        ])
        ->assertRedirect(route('admin.inventory.index'));

    $this->assertDatabaseHas('categories', ['id' => $category->id, 'active' => false]);
    $this->assertDatabaseHas('assets', ['id' => $asset->id]);
});

test('an inventory unit currently assigned to a loan cannot be edited', function () {
    $admin = User::factory()->admin()->create();
    $category = Category::create(['name' => 'Periferal']);
    $asset = Asset::create(['category_id' => $category->id, 'name' => 'Mouse']);
    $unit = AssetUnit::create([
        'asset_id' => $asset->id,
        'inventory_code' => 'MOU-001',
        'qr_token' => (string) Str::uuid(),
        'condition' => 'baik',
        'status' => 'dipinjam',
    ]);

    $this->actingAs($admin)
        ->patch(route('admin.units.update', $unit), [
            'condition' => 'rusak',
            'status' => 'nonaktif',
            'notes' => 'Tombol rusak',
        ])
        ->assertSessionHasErrors('status');

    $this->assertDatabaseHas('asset_units', [
        'id' => $unit->id,
        'status' => 'dipinjam',
        'condition' => 'baik',
    ]);
});

test('administrator can search and filter inventory units by code asset category status and condition', function () {
    $admin = User::factory()->admin()->create();
    $computerCategory = Category::create(['name' => 'Komputer']);
    $audioCategory = Category::create(['name' => 'Audio']);
    $workstation = Asset::create(['category_id' => $computerCategory->id, 'name' => 'Workstation']);
    $laptop = Asset::create(['category_id' => $computerCategory->id, 'name' => 'Laptop']);
    $speaker = Asset::create(['category_id' => $audioCategory->id, 'name' => 'Speaker']);
    $matchingUnit = AssetUnit::create([
        'asset_id' => $workstation->id,
        'inventory_code' => 'MATCH-001',
        'qr_token' => (string) Str::uuid(),
        'condition' => 'rusak',
        'status' => 'nonaktif',
    ]);
    $sameAssetUnit = AssetUnit::create([
        'asset_id' => $workstation->id,
        'inventory_code' => 'OTHER-001',
        'qr_token' => (string) Str::uuid(),
        'condition' => 'baik',
        'status' => 'tersedia',
    ]);
    $sameCategoryUnit = AssetUnit::create([
        'asset_id' => $laptop->id,
        'inventory_code' => 'OTHER-002',
        'qr_token' => (string) Str::uuid(),
        'condition' => 'rusak',
        'status' => 'nonaktif',
    ]);
    $otherCategoryUnit = AssetUnit::create([
        'asset_id' => $speaker->id,
        'inventory_code' => 'OTHER-003',
        'qr_token' => (string) Str::uuid(),
        'condition' => 'rusak',
        'status' => 'nonaktif',
    ]);

    $response = $this->actingAs($admin)
        ->get(route('admin.inventory.index', [
            'search' => 'MATCH-001',
            'category_id' => $computerCategory->id,
            'asset_id' => $workstation->id,
            'status' => 'nonaktif',
            'condition' => 'rusak',
        ]));

    $response->assertOk()
        ->assertSee('MATCH-001')
        ->assertDontSee('OTHER-001')
        ->assertDontSee('OTHER-002')
        ->assertDontSee('OTHER-003')
        ->assertViewHas('units', fn ($units) => $units->total() === 1
            && $units->first()->is($matchingUnit));

    $this->get(route('admin.inventory.index', ['search' => 'Workstation']))
        ->assertOk()
        ->assertSee($sameAssetUnit->inventory_code);
});
