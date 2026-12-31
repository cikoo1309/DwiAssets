<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\AssetUnit;
use App\Models\Loan;
use App\Models\LoanItem;
use App\Models\LoanUnit;
use App\Models\ReturnBatch;
use App\Models\ReturnItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LoanWorkflowService
{
    public function __construct(
        private ActivityLogger $activityLogger,
        private MySqlRoutineCaller $routineCaller,
        private TransactionConfirmationService $transactionConfirmations,
    ) {}

    /**
     * @param  array<int|string, int|string|null>  $items
     */
    public function createLoanRequest(User $borrower, array $items, string $dueDate): Loan
    {
        $quantities = collect($items)
            ->map(fn ($quantity) => (int) $quantity)
            ->filter(fn (int $quantity) => $quantity > 0);

        if ($quantities->isEmpty()) {
            throw ValidationException::withMessages([
                'items' => 'Pilih setidaknya satu alat dengan jumlah lebih dari nol.',
            ]);
        }

        if ($dueDate < today()->toDateString()) {
            throw ValidationException::withMessages([
                'due_date' => 'Tanggal rencana kembali tidak boleh lebih awal dari hari ini.',
            ]);
        }

        return DB::transaction(function () use ($borrower, $quantities, $dueDate): Loan {
            $assets = Asset::query()
                ->withCount([
                    'units as available_units_count' => fn ($query) => $query
                        ->where('status', 'tersedia')
                        ->where('condition', 'baik'),
                ])
                ->where('active', true)
                ->whereHas('category', fn ($query) => $query->where('active', true))
                ->whereIn('id', $quantities->keys())
                ->get()
                ->keyBy('id');

            foreach ($quantities as $assetId => $quantity) {
                $asset = $assets->get($assetId);

                if ($asset === null || $quantity > $asset->available_units_count) {
                    throw ValidationException::withMessages([
                        "items.{$assetId}" => 'Alat tidak aktif atau jumlah melebihi stok tersedia.',
                    ]);
                }
            }

            $loan = Loan::create([
                'borrower_id' => $borrower->getKey(),
                'requested_at' => now(),
                'due_date' => $dueDate,
                'status' => 'diajukan',
            ]);

            foreach ($quantities as $assetId => $quantity) {
                LoanItem::create([
                    'loan_id' => $loan->getKey(),
                    'asset_id' => $assetId,
                    'quantity' => $quantity,
                ]);
            }

            $this->transactionConfirmations->ensureForLoan($loan);
            $this->recordWorkflowActivity($borrower, 'loan.requested', $loan, 'Pengajuan peminjaman dibuat.');

            return $loan;
        });
    }

    /**
     * @param  array<int, string>  $qrTokens
     */
    public function handoffLoan(Loan $loan, User $staff, array $qrTokens): bool
    {
        if ($this->routineCaller->supportsStoredProcedures()) {
            $this->routineCaller->call(
                'CALL sp_setujui_peminjaman(?, ?, ?, ?)',
                [
                    $loan->getKey(),
                    $staff->getKey(),
                    json_encode(array_values($qrTokens), JSON_THROW_ON_ERROR),
                    now()->format('Y-m-d H:i:s'),
                ],
                'tokens',
            );

            return Loan::query()->findOrFail($loan->getKey())->status !== 'kedaluwarsa';
        }

        $expired = false;

        DB::transaction(function () use ($loan, $staff, $qrTokens, &$expired): void {
            $lockedLoan = Loan::query()->lockForUpdate()->findOrFail($loan->getKey());

            if ($lockedLoan->status !== 'diajukan') {
                throw ValidationException::withMessages([
                    'tokens' => 'Pengajuan ini tidak lagi dapat diproses.',
                ]);
            }

            $now = now();

            if (
                $lockedLoan->requested_at->toDateString() !== $now->toDateString()
                || $lockedLoan->due_date->toDateString() < $now->toDateString()
            ) {
                $lockedLoan->update(['status' => 'kedaluwarsa']);
                $this->recordWorkflowActivity($staff, 'loan.expired', $lockedLoan, 'Pengajuan melewati batas serah terima hari yang sama.');
                $expired = true;

                return;
            }

            $loanItems = $lockedLoan->items()->orderBy('id')->lockForUpdate()->get();
            $tokens = array_values($qrTokens);

            if (count($tokens) !== count(array_unique($tokens)) || count($tokens) !== $loanItems->sum('quantity')) {
                throw ValidationException::withMessages([
                    'tokens' => 'Jumlah scan unit harus sama dengan jumlah yang diminta untuk setiap jenis alat.',
                ]);
            }

            $units = AssetUnit::query()
                ->with(['asset.category'])
                ->whereIn('qr_token', $tokens)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($units->count() !== count($tokens)) {
                throw ValidationException::withMessages([
                    'tokens' => 'Satu atau beberapa QR tidak terdaftar.',
                ]);
            }

            $actualQuantities = $units->groupBy('asset_id')->map->count();

            foreach ($loanItems as $loanItem) {
                if (($actualQuantities->get($loanItem->asset_id) ?? 0) !== $loanItem->quantity) {
                    throw ValidationException::withMessages([
                        'tokens' => 'Jumlah unit hasil scan tidak cocok untuk setiap jenis alat yang diminta.',
                    ]);
                }
            }

            foreach ($units as $unit) {
                if (
                    $unit->status !== 'tersedia'
                    || $unit->condition !== 'baik'
                    || ! $unit->asset->active
                    || ! $unit->asset->category->active
                ) {
                    throw ValidationException::withMessages([
                        'tokens' => "Unit {$unit->inventory_code} tidak aktif, tidak tersedia, atau kondisinya bukan baik.",
                    ]);
                }
            }

            $loanItemsByAsset = $loanItems->keyBy('asset_id');

            foreach ($units as $unit) {
                $loanItem = $loanItemsByAsset->get($unit->asset_id);

                if ($loanItem === null) {
                    throw ValidationException::withMessages([
                        'tokens' => 'Jenis alat pada hasil scan tidak sesuai dengan pengajuan.',
                    ]);
                }

                LoanUnit::create([
                    'loan_item_id' => $loanItem->getKey(),
                    'asset_unit_id' => $unit->getKey(),
                    'status' => 'dipinjam',
                    'handed_over_at' => $now,
                ]);

                $unit->update(['status' => 'dipinjam']);
            }

            $lockedLoan->update([
                'staff_id' => $staff->getKey(),
                'loan_date' => $now->toDateString(),
                'status' => 'dipinjam',
                'approved_at' => $now,
            ]);

            $this->recordWorkflowActivity($staff, 'loan.handed_over', $lockedLoan, 'Unit diserahkan kepada peminjam.');
        });

        return ! $expired;
    }

    public function rejectLoan(Loan $loan, User $staff, string $reason): bool
    {
        if ($this->routineCaller->supportsStoredProcedures()) {
            $this->routineCaller->call(
                'CALL sp_tolak_peminjaman(?, ?, ?, ?)',
                [$loan->getKey(), $staff->getKey(), $reason, now()->format('Y-m-d H:i:s')],
                'reason',
            );

            return Loan::query()->findOrFail($loan->getKey())->status !== 'kedaluwarsa';
        }

        $expired = false;

        DB::transaction(function () use ($loan, $staff, $reason, &$expired): void {
            $lockedLoan = Loan::query()->lockForUpdate()->findOrFail($loan->getKey());

            if ($lockedLoan->status !== 'diajukan') {
                throw ValidationException::withMessages([
                    'reason' => 'Pengajuan ini tidak lagi dapat diproses.',
                ]);
            }

            if ($lockedLoan->requested_at->toDateString() !== today()->toDateString()) {
                $lockedLoan->update(['status' => 'kedaluwarsa']);
                $this->recordWorkflowActivity($staff, 'loan.expired', $lockedLoan, 'Pengajuan melewati batas serah terima hari yang sama.');
                $expired = true;

                return;
            }

            $lockedLoan->update([
                'staff_id' => $staff->getKey(),
                'status' => 'ditolak',
                'rejection_reason' => $reason,
            ]);

            $this->recordWorkflowActivity($staff, 'loan.rejected', $lockedLoan, 'Pengajuan peminjaman ditolak.');
        });

        return ! $expired;
    }

    public function cancelLoanRequest(Loan $loan, User $borrower): void
    {
        if ((int) $loan->borrower_id !== (int) $borrower->getKey()) {
            abort(404);
        }

        DB::transaction(function () use ($loan, $borrower): void {
            $lockedLoan = Loan::query()->lockForUpdate()->findOrFail($loan->getKey());

            if ($lockedLoan->status !== 'diajukan') {
                throw ValidationException::withMessages([
                    'loan' => 'Pengajuan hanya dapat dibatalkan sebelum unit diserahkan.',
                ]);
            }

            $lockedLoan->update(['status' => 'dibatalkan']);
            $this->recordWorkflowActivity($borrower, 'loan.cancelled', $lockedLoan, 'Peminjam membatalkan pengajuan sebelum serah terima.');
        });
    }

    public function expirePendingRequests(): int
    {
        $expiredCount = 0;
        $startOfToday = today();

        Loan::query()
            ->where('status', 'diajukan')
            ->whereDate('requested_at', '<', $startOfToday)
            ->orderBy('id')
            ->chunkById(100, function (Collection $loans) use (&$expiredCount): void {
                foreach ($loans as $candidate) {
                    $expired = DB::transaction(function () use ($candidate): bool {
                        $loan = Loan::query()->lockForUpdate()->find($candidate->getKey());

                        if (
                            $loan === null
                            || $loan->status !== 'diajukan'
                            || $loan->requested_at->toDateString() >= today()->toDateString()
                        ) {
                            return false;
                        }

                        $loan->update(['status' => 'kedaluwarsa']);
                        $this->recordWorkflowActivity(null, 'loan.expired', $loan, 'Pengajuan melewati batas serah terima hari yang sama.');

                        return true;
                    });

                    if ($expired) {
                        $expiredCount++;
                    }
                }
            });

        return $expiredCount;
    }

    /**
     * @param  array<int, string>  $qrTokens
     */
    public function requestReturn(Loan $loan, User $borrower, array $qrTokens): ReturnBatch
    {
        if ((int) $loan->borrower_id !== (int) $borrower->getKey()) {
            abort(404);
        }

        if ($this->routineCaller->supportsStoredProcedures()) {
            $connection = DB::connection();
            $connection->statement('SET @dwi_return_id = NULL');
            $this->routineCaller->call(
                'CALL sp_ajukan_pengembalian(?, ?, ?, ?, @dwi_return_id)',
                [
                    $loan->getKey(),
                    $borrower->getKey(),
                    json_encode(array_values($qrTokens), JSON_THROW_ON_ERROR),
                    now()->format('Y-m-d H:i:s'),
                ],
                'tokens',
            );

            $returnId = $connection->selectOne('SELECT @dwi_return_id AS id')->id;
            $returnBatch = ReturnBatch::query()->findOrFail($returnId);
            $this->transactionConfirmations->ensureForReturn($returnBatch);

            return $returnBatch;
        }

        return DB::transaction(function () use ($loan, $borrower, $qrTokens): ReturnBatch {
            $lockedLoan = Loan::query()->lockForUpdate()->findOrFail($loan->getKey());

            if (! in_array($lockedLoan->status, ['dipinjam', 'sebagian_dikembalikan'], true)) {
                throw ValidationException::withMessages([
                    'tokens' => 'Transaksi ini tidak memiliki unit yang dapat dikembalikan.',
                ]);
            }

            $tokens = array_values($qrTokens);

            if ($tokens === [] || count($tokens) !== count(array_unique($tokens))) {
                throw ValidationException::withMessages([
                    'tokens' => 'Pilih unit yang berbeda untuk pengembalian.',
                ]);
            }

            $assetUnits = AssetUnit::query()
                ->whereIn('qr_token', $tokens)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($assetUnits->count() !== count($tokens)) {
                throw ValidationException::withMessages([
                    'tokens' => 'Satu atau beberapa QR tidak terdaftar.',
                ]);
            }

            $loanUnits = LoanUnit::query()
                ->whereIn('asset_unit_id', $assetUnits->modelKeys())
                ->whereHas('loanItem', fn ($query) => $query->where('loan_id', $lockedLoan->getKey()))
                ->orderBy('asset_unit_id')
                ->lockForUpdate()
                ->get();

            if ($loanUnits->count() !== count($tokens)) {
                throw ValidationException::withMessages([
                    'tokens' => 'QR tersebut bukan bagian dari transaksi peminjaman ini.',
                ]);
            }

            foreach ($loanUnits as $loanUnit) {
                $assetUnit = $assetUnits->firstWhere('id', $loanUnit->asset_unit_id);

                if ($loanUnit->status !== 'dipinjam' || $assetUnit?->status !== 'dipinjam') {
                    throw ValidationException::withMessages([
                        'tokens' => 'Unit yang dipilih sudah dikembalikan atau sedang menunggu verifikasi.',
                    ]);
                }
            }

            $returnBatch = ReturnBatch::create([
                'loan_id' => $lockedLoan->getKey(),
                'borrower_id' => $borrower->getKey(),
                'status' => 'menunggu_verifikasi',
                'requested_at' => now(),
            ]);

            foreach ($loanUnits as $loanUnit) {
                ReturnItem::create([
                    'return_id' => $returnBatch->getKey(),
                    'loan_unit_id' => $loanUnit->getKey(),
                    'borrower_scanned_at' => now(),
                ]);

                $loanUnit->update(['status' => 'menunggu_verifikasi']);
            }

            $this->transactionConfirmations->ensureForReturn($returnBatch);
            $this->recordWorkflowActivity($borrower, 'return.requested', $returnBatch, 'Peminjam mengajukan pengembalian unit.');

            return $returnBatch;
        });
    }

    /**
     * @param  array<int, string>  $qrTokens
     * @param  array<int|string, string>  $conditions
     */
    public function verifyReturn(
        ReturnBatch $returnBatch,
        User $staff,
        array $qrTokens,
        array $conditions,
    ): void {
        if ($this->routineCaller->supportsStoredProcedures()) {
            $procedureConditions = collect($conditions)
                ->map(fn (string $condition, int|string $returnItemId) => [
                    'return_item_id' => (int) $returnItemId,
                    'returned_condition' => $condition,
                ])
                ->values()
                ->all();

            $this->routineCaller->call(
                'CALL sp_proses_pengembalian(?, ?, ?, ?, ?)',
                [
                    $returnBatch->getKey(),
                    $staff->getKey(),
                    json_encode(array_values($qrTokens), JSON_THROW_ON_ERROR),
                    json_encode((object) collect($procedureConditions)
                        ->mapWithKeys(fn (array $condition) => [
                            $condition['return_item_id'] => $condition['returned_condition'],
                        ])
                        ->all(), JSON_THROW_ON_ERROR),
                    now()->format('Y-m-d H:i:s'),
                ],
                'tokens',
            );

            return;
        }

        DB::transaction(function () use ($returnBatch, $staff, $qrTokens, $conditions): void {
            $loan = Loan::query()->lockForUpdate()->findOrFail($returnBatch->loan_id);
            $lockedBatch = ReturnBatch::query()->lockForUpdate()->findOrFail($returnBatch->getKey());

            if ($lockedBatch->status !== 'menunggu_verifikasi') {
                throw ValidationException::withMessages([
                    'tokens' => 'Batch pengembalian ini tidak lagi menunggu verifikasi.',
                ]);
            }

            $returnItems = $lockedBatch->items()->orderBy('id')->lockForUpdate()->get();
            $loanUnits = LoanUnit::query()
                ->whereIn('id', $returnItems->pluck('loan_unit_id'))
                ->orderBy('asset_unit_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $assetUnits = AssetUnit::query()
                ->whereIn('id', $loanUnits->pluck('asset_unit_id'))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $expectedTokens = $loanUnits
                ->map(fn (LoanUnit $loanUnit) => $assetUnits->get($loanUnit->asset_unit_id)?->qr_token)
                ->filter()
                ->sort()
                ->values()
                ->all();
            $scannedTokens = array_values($qrTokens);
            sort($scannedTokens);

            if (
                count($expectedTokens) !== $returnItems->count()
                || $scannedTokens !== $expectedTokens
                || count($conditions) !== $returnItems->count()
            ) {
                throw ValidationException::withMessages([
                    'tokens' => 'Scan Petugas harus cocok tepat dengan seluruh unit dalam batch.',
                ]);
            }

            $loanUnits->load('loanItem.asset.category');
            $conditionsByItem = collect($conditions)->mapWithKeys(
                fn (string $condition, int|string $itemId) => [(int) $itemId => $condition],
            );
            $now = now();
            $actualReturnDate = $now->copy()->startOfDay();

            foreach ($returnItems as $returnItem) {
                $loanUnit = $loanUnits->get($returnItem->loan_unit_id);
                $assetUnit = $assetUnits->get($loanUnit->asset_unit_id);
                $condition = $conditionsByItem->get($returnItem->getKey());

                if (
                    $loanUnit->status !== 'menunggu_verifikasi'
                    || $assetUnit->status !== 'dipinjam'
                    || ! in_array($condition, ['baik', 'rusak'], true)
                ) {
                    throw ValidationException::withMessages([
                        'conditions' => 'Status atau kondisi unit dalam batch tidak valid.',
                    ]);
                }

                $category = $loanUnit->loanItem->asset->category;
                $lateDays = max(0, (int) $loan->due_date->diffInDays($actualReturnDate, false));
                $dailyFineRate = $category->daily_fine_rate;

                $returnItem->update([
                    'staff_scanned_at' => $now,
                    'returned_condition' => $condition,
                    'actual_return_date' => $actualReturnDate->toDateString(),
                    'late_days' => $lateDays,
                    'fine_rate_snapshot' => $dailyFineRate,
                    'fine_amount' => $dailyFineRate === null ? null : $lateDays * $dailyFineRate,
                ]);

                $assetUnit->update([
                    'condition' => $condition,
                    'status' => $condition === 'baik' ? 'tersedia' : 'nonaktif',
                ]);
                $loanUnit->update(['status' => 'dikembalikan']);
            }

            $lockedBatch->update([
                'status' => 'diverifikasi',
                'staff_id' => $staff->getKey(),
                'verified_at' => $now,
            ]);

            $this->refreshLoanStatus($loan);
            $this->recordWorkflowActivity($staff, 'return.verified', $lockedBatch, 'Batch pengembalian diverifikasi.');
        });
    }

    public function rejectReturn(ReturnBatch $returnBatch, User $staff, string $reason): void
    {
        if ($this->routineCaller->supportsStoredProcedures()) {
            $this->routineCaller->call(
                'CALL sp_tolak_pengembalian(?, ?, ?, ?)',
                [$returnBatch->getKey(), $staff->getKey(), $reason, now()->format('Y-m-d H:i:s')],
                'reason',
            );

            return;
        }

        DB::transaction(function () use ($returnBatch, $staff, $reason): void {
            $loan = Loan::query()->lockForUpdate()->findOrFail($returnBatch->loan_id);
            $lockedBatch = ReturnBatch::query()->lockForUpdate()->findOrFail($returnBatch->getKey());

            if ($lockedBatch->status !== 'menunggu_verifikasi') {
                throw ValidationException::withMessages([
                    'reason' => 'Batch pengembalian ini tidak lagi menunggu verifikasi.',
                ]);
            }

            $returnItems = $lockedBatch->items()->orderBy('id')->lockForUpdate()->get();
            $loanUnits = LoanUnit::query()
                ->whereIn('id', $returnItems->pluck('loan_unit_id'))
                ->orderBy('asset_unit_id')
                ->lockForUpdate()
                ->get();

            foreach ($loanUnits as $loanUnit) {
                if ($loanUnit->status !== 'menunggu_verifikasi') {
                    throw ValidationException::withMessages([
                        'reason' => 'Status unit berubah; batch tidak dapat ditolak secara aman.',
                    ]);
                }

                $loanUnit->update(['status' => 'dipinjam']);
            }

            $lockedBatch->update([
                'status' => 'ditolak',
                'staff_id' => $staff->getKey(),
                'verified_at' => now(),
                'rejection_reason' => $reason,
            ]);

            $this->refreshLoanStatus($loan);
            $this->recordWorkflowActivity($staff, 'return.rejected', $lockedBatch, 'Batch pengembalian ditolak.');
        });
    }

    public function markUnitLost(LoanUnit $loanUnit, User $actor, string $reason): void
    {
        abort_unless($actor->status === 'aktif' && $actor->hasRole('admin', 'petugas'), 403);

        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'reason' => 'Alasan kehilangan wajib diisi.',
            ]);
        }

        if ($this->routineCaller->supportsStoredProcedures()) {
            $this->routineCaller->call(
                'CALL sp_tetapkan_unit_hilang(?, ?, ?, ?)',
                [
                    $loanUnit->getKey(),
                    $actor->getKey(),
                    $reason,
                    now()->format('Y-m-d H:i:s'),
                ],
                'reason',
            );

            return;
        }

        DB::transaction(function () use ($loanUnit, $actor, $reason): void {
            $loanId = LoanItem::query()->whereKey($loanUnit->loan_item_id)->value('loan_id');
            $loan = Loan::query()->lockForUpdate()->findOrFail($loanId);
            $lockedLoanUnit = LoanUnit::query()->lockForUpdate()->findOrFail($loanUnit->getKey());
            $assetUnit = AssetUnit::query()->lockForUpdate()->findOrFail($lockedLoanUnit->asset_unit_id);

            if (
                ! in_array($loan->status, ['dipinjam', 'sebagian_dikembalikan', 'perlu_penyelesaian'], true)
                || $lockedLoanUnit->status !== 'dipinjam'
                || $assetUnit->status !== 'dipinjam'
            ) {
                throw ValidationException::withMessages([
                    'reason' => 'Hanya unit yang masih berstatus dipinjam dapat ditetapkan hilang.',
                ]);
            }

            $lockedLoanUnit->update(['status' => 'hilang']);
            $assetUnit->update([
                'condition' => 'hilang',
                'status' => 'nonaktif',
            ]);

            $this->refreshLoanStatus($loan);
            $this->recordWorkflowActivity(
                $actor,
                'unit.lost',
                $lockedLoanUnit,
                'Unit '.$assetUnit->inventory_code.' dinyatakan hilang dari peminjaman #'.$loan->getKey().'. Alasan: '.$reason,
            );
        });
    }

    private function refreshLoanStatus(Loan $loan): void
    {
        $loanUnits = LoanUnit::query()
            ->whereHas('loanItem', fn ($query) => $query->where('loan_id', $loan->getKey()))
            ->get(['status']);
        $returnedCount = $loanUnits->where('status', 'dikembalikan')->count();
        $hasLostUnits = $loanUnits->contains(fn (LoanUnit $loanUnit) => $loanUnit->status === 'hilang');

        $status = match (true) {
            $hasLostUnits => 'perlu_penyelesaian',
            $returnedCount === $loanUnits->count() && $returnedCount > 0 => 'dikembalikan',
            $returnedCount > 0 => 'sebagian_dikembalikan',
            default => 'dipinjam',
        };

        $loan->update(['status' => $status]);
    }

    private function recordWorkflowActivity(?User $actor, string $action, Model $entity, string $description): void
    {
        if ($this->routineCaller->supportsStoredProcedures()) {
            return;
        }

        $this->activityLogger->record($actor, $action, $entity, $description);
    }
}
