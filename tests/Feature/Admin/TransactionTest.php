<?php

use App\Models\Asset;
use App\Models\AssetUnit;
use App\Models\Category;
use App\Models\Loan;
use App\Models\LoanItem;
use App\Models\LoanUnit;
use App\Models\ReturnBatch;
use App\Models\ReturnItem;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;

uses(LazilyRefreshDatabase::class);

test('administrator can inspect every loan and return batch without exposing QR tokens', function () {
    $admin = User::factory()->admin()->create();
    $borrower = User::factory()->create(['name' => 'Ayu Borrower', 'username' => 'ayu']);
    $staff = User::factory()->petugas()->create(['name' => 'Petugas Demo']);
    $category = Category::create(['name' => 'Perangkat']);
    $asset = Asset::create(['category_id' => $category->id, 'name' => 'PC Laboratorium']);
    $unit = AssetUnit::create([
        'asset_id' => $asset->id,
        'inventory_code' => 'PC-ADMIN-001',
        'qr_token' => (string) Str::uuid(),
        'condition' => 'baik',
        'status' => 'dipinjam',
    ]);
    $loan = Loan::create([
        'borrower_id' => $borrower->id,
        'staff_id' => $staff->id,
        'requested_at' => now(),
        'loan_date' => today(),
        'due_date' => today()->addDays(2),
        'status' => 'dipinjam',
        'approved_at' => now(),
    ]);
    $loanItem = LoanItem::create([
        'loan_id' => $loan->id,
        'asset_id' => $asset->id,
        'quantity' => 1,
    ]);
    $loanUnit = LoanUnit::create([
        'loan_item_id' => $loanItem->id,
        'asset_unit_id' => $unit->id,
        'status' => 'menunggu_verifikasi',
        'handed_over_at' => now()->subDay(),
    ]);
    $returnBatch = ReturnBatch::create([
        'loan_id' => $loan->id,
        'borrower_id' => $borrower->id,
        'status' => 'menunggu_verifikasi',
        'requested_at' => now(),
    ]);
    ReturnItem::create([
        'return_id' => $returnBatch->id,
        'loan_unit_id' => $loanUnit->id,
        'borrower_scanned_at' => now(),
    ]);

    $this->actingAs($admin)
        ->get(route('admin.transactions.index'))
        ->assertOk()
        ->assertSee('Peminjaman #'.$loan->id)
        ->assertSee('Batch #'.$returnBatch->id)
        ->assertSee('Ayu Borrower');

    $this->get(route('admin.transactions.show', $loan))
        ->assertOk()
        ->assertSee($unit->inventory_code)
        ->assertSee('Riwayat pengembalian')
        ->assertDontSee($unit->qr_token);

    $this->get(route('admin.returns.show', $returnBatch))
        ->assertOk()
        ->assertSee($unit->inventory_code)
        ->assertSee('Scan peminjam')
        ->assertDontSee($unit->qr_token);
});

test('non-administrators cannot view all loans or return batches', function () {
    $petugas = User::factory()->petugas()->create();

    $this->actingAs($petugas)
        ->get(route('admin.transactions.index'))
        ->assertForbidden();
});
