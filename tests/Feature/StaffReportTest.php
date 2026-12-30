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

test('staff report filters transactions and includes per-unit return and overdue details', function () {
    $category = Category::create(['name' => 'Audio']);
    $asset = Asset::create(['category_id' => $category->id, 'name' => 'Microphone']);
    $units = collect([
        AssetUnit::create([
            'asset_id' => $asset->id,
            'inventory_code' => 'MIC-001',
            'qr_token' => (string) Str::uuid(),
            'condition' => 'baik',
            'status' => 'dipinjam',
        ]),
        AssetUnit::create([
            'asset_id' => $asset->id,
            'inventory_code' => 'MIC-002',
            'qr_token' => (string) Str::uuid(),
            'condition' => 'baik',
            'status' => 'dipinjam',
        ]),
    ]);
    $borrower = User::factory()->create(['name' => 'Ayu Borrower', 'username' => 'ayu']);
    $staff = User::factory()->petugas()->create();
    $loan = Loan::create([
        'borrower_id' => $borrower->id,
        'staff_id' => $staff->id,
        'requested_at' => now()->subDays(3),
        'loan_date' => today()->subDays(2),
        'due_date' => today()->subDay(),
        'status' => 'sebagian_dikembalikan',
        'approved_at' => now()->subDays(2),
    ]);
    $loanItem = LoanItem::create([
        'loan_id' => $loan->id,
        'asset_id' => $asset->id,
        'quantity' => 2,
    ]);
    $returnedLoanUnit = LoanUnit::create([
        'loan_item_id' => $loanItem->id,
        'asset_unit_id' => $units[0]->id,
        'status' => 'dikembalikan',
        'handed_over_at' => now()->subDays(2),
    ]);
    LoanUnit::create([
        'loan_item_id' => $loanItem->id,
        'asset_unit_id' => $units[1]->id,
        'status' => 'dipinjam',
        'handed_over_at' => now()->subDays(2),
    ]);
    $returnBatch = ReturnBatch::create([
        'loan_id' => $loan->id,
        'borrower_id' => $borrower->id,
        'staff_id' => $staff->id,
        'status' => 'diverifikasi',
        'requested_at' => now(),
        'verified_at' => now(),
    ]);
    ReturnItem::create([
        'return_id' => $returnBatch->id,
        'loan_unit_id' => $returnedLoanUnit->id,
        'borrower_scanned_at' => now()->subMinutes(10),
        'staff_scanned_at' => now(),
        'returned_condition' => 'baik',
        'actual_return_date' => today(),
        'late_days' => 1,
        'fine_rate_snapshot' => null,
        'fine_amount' => null,
    ]);
    $otherBorrower = User::factory()->create(['name' => 'Other Borrower', 'username' => 'other']);
    Loan::create([
        'borrower_id' => $otherBorrower->id,
        'requested_at' => now(),
        'due_date' => today(),
        'status' => 'dipinjam',
    ]);

    $this->actingAs($staff)
        ->get(route('staff.reports.index', [
            'from' => today()->subDays(3)->toDateString(),
            'to' => today()->toDateString(),
            'status' => 'sebagian_dikembalikan',
            'borrower' => 'ayu',
            'category_id' => $category->id,
            'asset_id' => $asset->id,
        ]))
        ->assertOk()
        ->assertSee('Ayu Borrower')
        ->assertSee('MIC-001')
        ->assertSee('MIC-002')
        ->assertSee('Terlambat')
        ->assertSee('Belum dikonfigurasi')
        ->assertSee('window.print()', false)
        ->assertDontSee('Other Borrower');
});

test('borrowers cannot access the staff report', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('staff.reports.index'))
        ->assertForbidden();
});

test('report rejects an end date earlier than its start date', function () {
    $staff = User::factory()->petugas()->create();

    $this->actingAs($staff)
        ->get(route('staff.reports.index', [
            'from' => today()->toDateString(),
            'to' => today()->subDay()->toDateString(),
        ]))
        ->assertSessionHasErrors('to');
});
