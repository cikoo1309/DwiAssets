<?php

use App\Models\ActivityLog;
use App\Models\Asset;
use App\Models\AssetUnit;
use App\Models\Category;
use App\Models\Loan;
use App\Models\LoanItem;
use App\Models\LoanUnit;
use App\Models\ReturnBatch;
use App\Models\ReturnItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;

$databaseTestTrait = in_array(env('DB_CONNECTION'), ['mysql', 'mariadb'], true)
    ? DatabaseMigrations::class
    : LazilyRefreshDatabase::class;

uses($databaseTestTrait);

/**
 * @return array{asset: Asset, units: Collection<int, AssetUnit>}
 */
function makeLoanAsset(string $name, int $unitCount = 1, ?int $dailyFineRate = null): array
{
    $category = Category::create([
        'name' => $name.' category',
        'daily_fine_rate' => $dailyFineRate,
    ]);
    $asset = Asset::create([
        'category_id' => $category->id,
        'name' => $name,
    ]);
    $units = new Collection;

    for ($index = 1; $index <= $unitCount; $index++) {
        $units->push(AssetUnit::create([
            'asset_id' => $asset->id,
            'inventory_code' => Str::upper(Str::substr($name, 0, 3)).'-'.Str::random(6),
            'qr_token' => (string) Str::uuid(),
            'condition' => 'baik',
            'status' => 'tersedia',
        ]));
    }

    return ['asset' => $asset, 'units' => $units];
}

/**
 * @param  array<int, array{asset: Asset, quantity: int}>  $requestedItems
 */
function makePendingLoan(User $borrower, array $requestedItems, string $dueDate, ?DateTimeInterface $requestedAt = null): Loan
{
    $loan = Loan::create([
        'borrower_id' => $borrower->id,
        'requested_at' => $requestedAt ?? now(),
        'due_date' => $dueDate,
        'status' => 'diajukan',
    ]);

    foreach ($requestedItems as $requestedItem) {
        LoanItem::create([
            'loan_id' => $loan->id,
            'asset_id' => $requestedItem['asset']->id,
            'quantity' => $requestedItem['quantity'],
        ]);
    }

    return $loan;
}

/**
 * @param  array<int, AssetUnit>  $units
 */
function makeActiveLoan(User $borrower, array $units, string $dueDate): Loan
{
    $assetsById = [];

    foreach ($units as $unit) {
        $assetsById[$unit->asset_id] = $unit->asset;
    }

    $requestedItems = [];

    foreach ($assetsById as $asset) {
        $assetUnits = array_values(array_filter($units, fn (AssetUnit $unit) => $unit->asset_id === $asset->id));
        $requestedItems[] = ['asset' => $asset, 'quantity' => count($assetUnits)];
    }

    $loan = makePendingLoan($borrower, $requestedItems, $dueDate);
    $loan->update([
        'staff_id' => User::factory()->petugas()->create()->id,
        'loan_date' => today(),
        'status' => 'dipinjam',
        'approved_at' => now(),
    ]);

    foreach ($units as $unit) {
        $loanItem = $loan->items()->where('asset_id', $unit->asset_id)->firstOrFail();
        $unit->update(['status' => 'dipinjam']);
        LoanUnit::create([
            'loan_item_id' => $loanItem->id,
            'asset_unit_id' => $unit->id,
            'status' => 'dipinjam',
            'handed_over_at' => now(),
        ]);
    }

    return $loan;
}

test('borrower can request multiple asset types without reserving inventory', function () {
    $borrower = User::factory()->create();
    $computers = makeLoanAsset('PC', 2);
    $mice = makeLoanAsset('Mouse', 3);

    $this->actingAs($borrower)
        ->post(route('borrower.loans.store'), [
            'due_date' => today()->addDays(2)->toDateString(),
            'items' => [
                $computers['asset']->id => 1,
                $mice['asset']->id => 2,
            ],
        ])
        ->assertRedirect();

    $loan = Loan::query()->whereBelongsTo($borrower, 'borrower')->firstOrFail();

    expect($loan->status)->toBe('diajukan')
        ->and($loan->items)->toHaveCount(2)
        ->and($computers['units']->every(fn (AssetUnit $unit) => $unit->fresh()->status === 'tersedia'))->toBeTrue()
        ->and($mice['units']->every(fn (AssetUnit $unit) => $unit->fresh()->status === 'tersedia'))->toBeTrue();
});

test('loan request cannot exceed currently available stock', function () {
    $borrower = User::factory()->create();
    $asset = makeLoanAsset('Monitor')['asset'];

    $this->actingAs($borrower)
        ->post(route('borrower.loans.store'), [
            'due_date' => today()->toDateString(),
            'items' => [$asset->id => 2],
        ])
        ->assertSessionHasErrors("items.{$asset->id}");

    $this->assertDatabaseCount('loans', 0);
});

test('staff handoff requires the requested count for each asset type and rolls back invalid scans', function () {
    $borrower = User::factory()->create();
    $staff = User::factory()->petugas()->create();
    $pcs = makeLoanAsset('PC', 2);
    $mice = makeLoanAsset('Mouse', 2);
    $loan = makePendingLoan($borrower, [
        ['asset' => $pcs['asset'], 'quantity' => 1],
        ['asset' => $mice['asset'], 'quantity' => 1],
    ], today()->toDateString());

    $this->actingAs($staff)
        ->post(route('staff.loans.approve', $loan), [
            'tokens' => [$pcs['units'][0]->qr_token, $pcs['units'][1]->qr_token],
        ])
        ->assertSessionHasErrors('tokens');

    expect($loan->fresh()->status)->toBe('diajukan')
        ->and($pcs['units']->every(fn (AssetUnit $unit) => $unit->fresh()->status === 'tersedia'))->toBeTrue();

    $this->post(route('staff.loans.approve', $loan), [
        'tokens' => $pcs['units'][0]->qr_token."\n".$mice['units'][0]->qr_token,
    ])->assertRedirect(route('staff.loans.show', $loan));

    expect($loan->fresh()->status)->toBe('dipinjam')
        ->and(LoanUnit::query()->whereHas('loanItem', fn ($query) => $query->where('loan_id', $loan->id))->count())->toBe(2)
        ->and($pcs['units'][0]->fresh()->status)->toBe('dipinjam')
        ->and($mice['units'][0]->fresh()->status)->toBe('dipinjam');
});

test('an old same-day request expires instead of handing over units', function () {
    $borrower = User::factory()->create();
    $staff = User::factory()->petugas()->create();
    $asset = makeLoanAsset('Keyboard')['asset'];
    $unit = $asset->units()->firstOrFail();
    $loan = makePendingLoan(
        $borrower,
        [['asset' => $asset, 'quantity' => 1]],
        today()->addDay()->toDateString(),
        now()->subDay(),
    );

    $this->actingAs($staff)
        ->post(route('staff.loans.approve', $loan), ['tokens' => [$unit->qr_token]])
        ->assertRedirect(route('staff.loans.show', $loan));

    expect($loan->fresh()->status)->toBe('kedaluwarsa')
        ->and($unit->fresh()->status)->toBe('tersedia');
});

test('scheduled expiry marks stale requests and writes an audit record', function () {
    $borrower = User::factory()->create();
    $asset = makeLoanAsset('Projector');
    $loan = makePendingLoan(
        $borrower,
        [['asset' => $asset['asset'], 'quantity' => 1]],
        today()->toDateString(),
        now()->subDay(),
    );

    $this->artisan('loans:expire-pending')->assertSuccessful();

    expect($loan->fresh()->status)->toBe('kedaluwarsa')
        ->and(ActivityLog::query()->where('action', 'loan.expired')->where('entity_id', $loan->id)->exists())->toBeTrue();
});

test('borrower can cancel an owned request before units are handed over', function () {
    $borrower = User::factory()->create();
    $asset = makeLoanAsset('Printer');
    $loan = makePendingLoan($borrower, [['asset' => $asset['asset'], 'quantity' => 1]], today()->toDateString());

    $this->actingAs($borrower)
        ->post(route('borrower.loans.cancel', $loan))
        ->assertRedirect(route('borrower.loans.show', $loan));

    expect($loan->fresh()->status)->toBe('dibatalkan')
        ->and(ActivityLog::query()->where('action', 'loan.cancelled')->where('entity_id', $loan->id)->exists())->toBeTrue();
});

test('borrower cannot cancel a loan after staff has handed over units', function () {
    $borrower = User::factory()->create();
    $staff = User::factory()->petugas()->create();
    $asset = makeLoanAsset('Camera');
    $loan = makePendingLoan($borrower, [['asset' => $asset['asset'], 'quantity' => 1]], today()->toDateString());
    $unit = $asset['units'][0];

    $this->actingAs($staff)
        ->post(route('staff.loans.approve', $loan), ['tokens' => [$unit->qr_token]])
        ->assertRedirect(route('staff.loans.show', $loan));

    $this->actingAs($borrower)
        ->post(route('borrower.loans.cancel', $loan))
        ->assertSessionHasErrors('loan');

    expect($loan->fresh()->status)->toBe('dipinjam')
        ->and($unit->fresh()->status)->toBe('dipinjam');
});

test('borrower can request one partial return without making the unit available', function () {
    $borrower = User::factory()->create();
    $asset = makeLoanAsset('Headset', 2);
    $loan = makeActiveLoan($borrower, $asset['units']->all(), today()->addDays(2)->toDateString());
    $unit = $asset['units'][0];

    $this->actingAs($borrower)
        ->post(route('borrower.returns.store', $loan), ['tokens' => [$unit->qr_token]])
        ->assertRedirect(route('borrower.loans.show', $loan));

    $returnBatch = ReturnBatch::query()->firstOrFail();
    $loanUnit = LoanUnit::query()->where('asset_unit_id', $unit->id)->firstOrFail();

    expect($returnBatch->status)->toBe('menunggu_verifikasi')
        ->and($loanUnit->status)->toBe('menunggu_verifikasi')
        ->and($unit->fresh()->status)->toBe('dipinjam');
});

test('borrower return request rejects an unknown qr without changing transaction state', function () {
    $borrower = User::factory()->create();
    $asset = makeLoanAsset('Keyboard');
    $loan = makeActiveLoan($borrower, $asset['units']->all(), today()->addDay()->toDateString());
    $unit = $asset['units']->firstOrFail();

    $this->actingAs($borrower)
        ->post(route('borrower.returns.store', $loan), ['tokens' => [(string) Str::uuid()]])
        ->assertSessionHasErrors('tokens');

    expect(ReturnBatch::query()->where('loan_id', $loan->id)->exists())->toBeFalse()
        ->and(LoanUnit::query()->where('asset_unit_id', $unit->id)->value('status'))->toBe('dipinjam')
        ->and($unit->fresh()->status)->toBe('dipinjam');
});

test('staff must scan the exact return batch before confirming conditions', function () {
    $borrower = User::factory()->create();
    $staff = User::factory()->petugas()->create();
    $asset = makeLoanAsset('Mouse', 2);
    $loan = makeActiveLoan($borrower, $asset['units']->all(), today()->addDay()->toDateString());
    $returnUnit = $asset['units'][0];
    $wrongUnit = $asset['units'][1];

    $this->actingAs($borrower)
        ->post(route('borrower.returns.store', $loan), ['tokens' => [$returnUnit->qr_token]]);
    $returnBatch = ReturnBatch::query()->firstOrFail();
    $returnItem = ReturnItem::query()->where('return_id', $returnBatch->id)->firstOrFail();

    $this->actingAs($staff)
        ->post(route('staff.returns.verify', $returnBatch), [
            'tokens' => [$wrongUnit->qr_token],
            'conditions' => [$returnItem->id => 'baik'],
        ])
        ->assertSessionHasErrors('tokens');

    expect($returnBatch->fresh()->status)->toBe('menunggu_verifikasi')
        ->and($returnUnit->fresh()->status)->toBe('dipinjam')
        ->and($returnItem->fresh()->staff_scanned_at)->toBeNull();
});

test('verified partial returns update unit and parent statuses and snapshot late fee policy', function () {
    $borrower = User::factory()->create();
    $staff = User::factory()->petugas()->create();
    $asset = makeLoanAsset('Monitor', 2, 5000);
    $loan = makeActiveLoan($borrower, $asset['units']->all(), today()->subDays(2)->toDateString());
    $returnedUnit = $asset['units'][0];

    $this->actingAs($borrower)
        ->post(route('borrower.returns.store', $loan), ['tokens' => [$returnedUnit->qr_token]]);
    $returnBatch = ReturnBatch::query()->firstOrFail();
    $returnItem = ReturnItem::query()->where('return_id', $returnBatch->id)->firstOrFail();

    $this->actingAs($staff)
        ->post(route('staff.returns.verify', $returnBatch), [
            'tokens' => [$returnedUnit->qr_token],
            'conditions' => [$returnItem->id => 'rusak'],
        ])
        ->assertRedirect(route('staff.returns.show', $returnBatch));

    $returnItem->refresh();

    expect($loan->fresh()->status)->toBe('sebagian_dikembalikan')
        ->and($returnedUnit->fresh()->status)->toBe('nonaktif')
        ->and($returnedUnit->fresh()->condition)->toBe('rusak')
        ->and($returnItem->returned_condition)->toBe('rusak')
        ->and($returnItem->late_days)->toBe(2)
        ->and($returnItem->fine_rate_snapshot)->toBe(5000)
        ->and($returnItem->fine_amount)->toBe(10000);
});

test('returning every unit completes the loan and records an unset fine rate as unknown', function () {
    $borrower = User::factory()->create();
    $staff = User::factory()->petugas()->create();
    $asset = makeLoanAsset('Webcam');
    $loan = makeActiveLoan($borrower, $asset['units']->all(), today()->toDateString());
    $unit = $asset['units'][0];

    $this->actingAs($borrower)
        ->post(route('borrower.returns.store', $loan), ['tokens' => $unit->qr_token])
        ->assertRedirect(route('borrower.loans.show', $loan));

    $returnBatch = ReturnBatch::query()->firstOrFail();
    $returnItem = ReturnItem::query()->firstOrFail();

    $this->actingAs($staff)
        ->post(route('staff.returns.verify', $returnBatch), [
            'tokens' => $unit->qr_token,
            'conditions' => [$returnItem->id => 'baik'],
        ])
        ->assertRedirect(route('staff.returns.show', $returnBatch));

    expect($loan->fresh()->status)->toBe('dikembalikan')
        ->and($unit->fresh()->status)->toBe('tersedia')
        ->and($returnItem->fresh()->late_days)->toBe(0)
        ->and($returnItem->fresh()->fine_rate_snapshot)->toBeNull()
        ->and($returnItem->fresh()->fine_amount)->toBeNull();
});

test('rejected return batch restores loan-unit state and preserves the inventory as borrowed', function () {
    $borrower = User::factory()->create();
    $staff = User::factory()->petugas()->create();
    $asset = makeLoanAsset('Keyboard');
    $loan = makeActiveLoan($borrower, $asset['units']->all(), today()->addDay()->toDateString());
    $unit = $asset['units'][0];

    $this->actingAs($borrower)
        ->post(route('borrower.returns.store', $loan), ['tokens' => [$unit->qr_token]]);
    $returnBatch = ReturnBatch::query()->firstOrFail();

    $this->actingAs($staff)
        ->post(route('staff.returns.reject', $returnBatch), ['reason' => 'Unit tidak diserahkan'])
        ->assertRedirect(route('staff.returns.show', $returnBatch));

    $this->post(route('staff.returns.reject', $returnBatch), ['reason' => 'Percobaan kedua'])
        ->assertSessionHasErrors('reason');

    expect($returnBatch->fresh()->status)->toBe('ditolak')
        ->and($returnBatch->fresh()->rejection_reason)->toBe('Unit tidak diserahkan')
        ->and($unit->fresh()->status)->toBe('dipinjam')
        ->and(LoanUnit::query()->where('asset_unit_id', $unit->id)->value('status'))->toBe('dipinjam');
});

test('borrowers cannot view another borrowers loan', function () {
    $owner = User::factory()->create();
    $otherBorrower = User::factory()->create();
    $asset = makeLoanAsset('PC');
    $loan = makePendingLoan($owner, [['asset' => $asset['asset'], 'quantity' => 1]], today()->toDateString());

    $this->actingAs($otherBorrower)
        ->get(route('borrower.loans.show', $loan))
        ->assertNotFound();
});

test('borrower and staff workflow screens include QR scanning with manual fallback', function () {
    $borrower = User::factory()->create();
    $staff = User::factory()->petugas()->create();
    $asset = makeLoanAsset('Microphone');
    $loan = makePendingLoan($borrower, [['asset' => $asset['asset'], 'quantity' => 1]], today()->toDateString());
    $unit = $asset['units'][0];

    $this->actingAs($borrower)
        ->get(route('borrower.loans.create'))
        ->assertOk()
        ->assertSee('Ajukan peminjaman');
    $this->get(route('borrower.loans.index'))->assertOk();
    $this->get(route('borrower.loans.show', $loan))->assertOk();

    $this->actingAs($staff)
        ->get(route('staff.loans.index'))
        ->assertOk();
    $this->get(route('staff.loans.show', $loan))
        ->assertOk()
        ->assertSee('data-qr-scanner');
    $this->post(route('staff.loans.approve', $loan), ['tokens' => [$unit->qr_token]]);
    $this->actingAs($borrower)->post(route('borrower.returns.store', $loan), ['tokens' => [$unit->qr_token]]);
    $this->actingAs($borrower)->get(route('borrower.loans.show', $loan))
        ->assertOk()
        ->assertSee('data-qr-scanner')
        ->assertSee('masukkan atau tempel token pada kolom di atas.');
    $returnBatch = ReturnBatch::query()->firstOrFail();

    $this->actingAs($staff)
        ->get(route('staff.returns.index'))
        ->assertOk()
        ->assertSee($unit->inventory_code);
    $this->get(route('staff.returns.show', $returnBatch))
        ->assertOk()
        ->assertSee('data-qr-scanner');
});

test('borrower cannot cancel or return another borrowers loan', function () {
    $owner = User::factory()->create();
    $otherBorrower = User::factory()->create();
    $pendingAsset = makeLoanAsset('Scanner');
    $pendingLoan = makePendingLoan($owner, [['asset' => $pendingAsset['asset'], 'quantity' => 1]], today()->toDateString());
    $activeAsset = makeLoanAsset('Dock');
    $activeLoan = makeActiveLoan($owner, $activeAsset['units']->all(), today()->addDay()->toDateString());

    $this->actingAs($otherBorrower)
        ->post(route('borrower.loans.cancel', $pendingLoan))
        ->assertNotFound();

    $this->post(route('borrower.returns.store', $activeLoan), [
        'tokens' => [$activeAsset['units'][0]->qr_token],
    ])->assertNotFound();

    expect($pendingLoan->fresh()->status)->toBe('diajukan')
        ->and(ReturnBatch::query()->where('loan_id', $activeLoan->id)->exists())->toBeFalse();
});

test('petugas and administrator can report borrowed units lost with reasons and audit history', function () {
    $borrower = User::factory()->create();
    $asset = makeLoanAsset('Laptop', 2);
    $loan = makeActiveLoan($borrower, $asset['units']->all(), today()->addDays(2)->toDateString());
    $loanUnits = LoanUnit::query()
        ->whereIn('asset_unit_id', $asset['units']->modelKeys())
        ->orderBy('asset_unit_id')
        ->get()
        ->keyBy('asset_unit_id');
    $petugas = User::factory()->petugas()->create();
    $admin = User::factory()->admin()->create();

    $this->actingAs($petugas)
        ->post(route('loan-units.lost.store', $loanUnits->get($asset['units'][0]->id)), [
            'reason' => 'Tidak ditemukan setelah pemeriksaan ruang.',
        ])
        ->assertRedirect(route('loan-units.lost.index'));

    $this->actingAs($admin)
        ->post(route('loan-units.lost.store', $loanUnits->get($asset['units'][1]->id)), [
            'reason' => 'Peminjam mengonfirmasi kehilangan unit.',
        ])
        ->assertRedirect(route('loan-units.lost.index'));

    expect($loan->fresh()->status)->toBe('perlu_penyelesaian');

    foreach ($asset['units'] as $unit) {
        $loanUnit = $loanUnits->get($unit->id);

        $this->assertDatabaseHas('loan_units', [
            'id' => $loanUnit->id,
            'status' => 'hilang',
        ]);
        $this->assertDatabaseHas('asset_units', [
            'id' => $unit->id,
            'condition' => 'hilang',
            'status' => 'nonaktif',
        ]);
    }

    $this->assertDatabaseHas('activity_logs', [
        'actor_id' => $petugas->id,
        'action' => 'unit.lost',
        'entity_type' => 'LoanUnit',
        'entity_id' => $loanUnits->get($asset['units'][0]->id)->id,
        'description' => 'Unit '.$asset['units'][0]->inventory_code.' dinyatakan hilang dari peminjaman #'.$loan->id.'. Alasan: Tidak ditemukan setelah pemeriksaan ruang.',
    ]);
    $this->assertDatabaseHas('activity_logs', [
        'actor_id' => $admin->id,
        'action' => 'unit.lost',
        'entity_type' => 'LoanUnit',
        'entity_id' => $loanUnits->get($asset['units'][1]->id)->id,
        'description' => 'Unit '.$asset['units'][1]->inventory_code.' dinyatakan hilang dari peminjaman #'.$loan->id.'. Alasan: Peminjam mengonfirmasi kehilangan unit.',
    ]);
});

test('only administrators and petugas can open the lost-unit workflow', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('loan-units.lost.index'))
        ->assertOk();

    $this->actingAs(User::factory()->petugas()->create())
        ->get(route('loan-units.lost.index'))
        ->assertOk();

    $this->actingAs(User::factory()->create())
        ->get(route('loan-units.lost.index'))
        ->assertForbidden();
});

test('a pending return verification prevents a unit from being declared lost', function () {
    $borrower = User::factory()->create();
    $petugas = User::factory()->petugas()->create();
    $asset = makeLoanAsset('Camera');
    $loan = makeActiveLoan($borrower, $asset['units']->all(), today()->addDays(2)->toDateString());
    $loanUnit = LoanUnit::query()->where('asset_unit_id', $asset['units'][0]->id)->firstOrFail();

    $this->actingAs($petugas)
        ->post(route('loan-units.lost.store', $loanUnit), ['reason' => ''])
        ->assertSessionHasErrors('reason');

    $this->actingAs($borrower)
        ->post(route('borrower.returns.store', $loan), ['tokens' => [$asset['units'][0]->qr_token]])
        ->assertRedirect();

    $this->actingAs($petugas)
        ->post(route('loan-units.lost.store', $loanUnit), [
            'reason' => 'Unit tidak ditemukan saat proses pemeriksaan.',
        ])
        ->assertSessionHasErrors('reason');

    $this->assertDatabaseHas('loan_units', [
        'id' => $loanUnit->id,
        'status' => 'menunggu_verifikasi',
    ]);
    $this->assertDatabaseHas('asset_units', [
        'id' => $asset['units'][0]->id,
        'condition' => 'baik',
        'status' => 'dipinjam',
    ]);
});
