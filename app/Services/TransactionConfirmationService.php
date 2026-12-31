<?php

namespace App\Services;

use App\Models\Loan;
use App\Models\ReturnBatch;
use App\Models\TransactionConfirmation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class TransactionConfirmationService
{
    private const TOKEN_LIFETIME_MINUTES = 30;

    private const CODE_MAX_ATTEMPTS = 5;

    private const CODE_ATTEMPT_DECAY_SECONDS = 900;

    private const STAFF_VERIFICATION_LIFETIME_MINUTES = 10;

    private const STAFF_SESSION_KEY = 'staff.transaction_confirmation';

    public function ensureForLoan(Loan $loan): TransactionConfirmation
    {
        return DB::transaction(function () use ($loan): TransactionConfirmation {
            $lockedLoan = Loan::query()->lockForUpdate()->findOrFail($loan->getKey());

            if ($lockedLoan->status !== 'diajukan') {
                throw ValidationException::withMessages([
                    'loan' => 'QR transaksi hanya tersedia selama pengajuan menunggu petugas.',
                ]);
            }

            $confirmation = $lockedLoan->confirmation()->lockForUpdate()->first();

            return $this->ensureCurrent($confirmation, [
                'loan_id' => $lockedLoan->getKey(),
                'return_id' => null,
            ]);
        });
    }

    public function ensureForReturn(ReturnBatch $returnBatch): TransactionConfirmation
    {
        return DB::transaction(function () use ($returnBatch): TransactionConfirmation {
            $lockedReturn = ReturnBatch::query()->lockForUpdate()->findOrFail($returnBatch->getKey());

            if ($lockedReturn->status !== 'menunggu_verifikasi') {
                throw ValidationException::withMessages([
                    'return' => 'QR transaksi hanya tersedia selama pengembalian menunggu petugas.',
                ]);
            }

            $confirmation = $lockedReturn->confirmation()->lockForUpdate()->first();

            return $this->ensureCurrent($confirmation, [
                'loan_id' => null,
                'return_id' => $lockedReturn->getKey(),
            ]);
        });
    }

    public function findByQrToken(string $type, string $token): TransactionConfirmation
    {
        $confirmation = $this->eligibleConfirmations($type)
            ->where('qr_token_hash', hash('sha256', strtolower($token)))
            ->first();

        if ($confirmation === null) {
            throw ValidationException::withMessages([
                'qr_token' => 'QR transaksi tidak valid, kedaluwarsa, atau sudah diproses.',
            ]);
        }

        return $confirmation;
    }

    public function findByAlternativeCode(string $type, string $code, User $staff, string $ip): TransactionConfirmation
    {
        $limiterKey = $this->codeLimiterKey($staff, $ip);

        if (RateLimiter::tooManyAttempts($limiterKey, self::CODE_MAX_ATTEMPTS)) {
            abort(429, 'Terlalu banyak percobaan kode. Coba kembali setelah masa pembatasan berakhir.');
        }

        $confirmation = $this->eligibleConfirmations($type)
            ->where('alternative_code_hash', $this->hashAlternativeCode($code))
            ->first();

        if ($confirmation === null) {
            RateLimiter::hit($limiterKey, self::CODE_ATTEMPT_DECAY_SECONDS);

            if (RateLimiter::tooManyAttempts($limiterKey, self::CODE_MAX_ATTEMPTS)) {
                abort(429, 'Terlalu banyak percobaan kode. Coba kembali setelah masa pembatasan berakhir.');
            }

            throw ValidationException::withMessages([
                'alternative_code' => 'Kode alternatif tidak valid, kedaluwarsa, atau sudah diproses.',
            ]);
        }

        RateLimiter::clear($limiterKey);

        return $confirmation;
    }

    public function rememberForStaff(
        Request $request,
        User $staff,
        string $type,
        TransactionConfirmation $confirmation,
    ): void {
        $transactionId = $type === 'loan' ? $confirmation->loan_id : $confirmation->return_id;

        $request->session()->put(self::STAFF_SESSION_KEY, [
            'staff_id' => (int) $staff->getKey(),
            'type' => $type,
            'transaction_id' => (int) $transactionId,
            'confirmation_id' => (int) $confirmation->getKey(),
            'confirmation_expires_at' => $confirmation->expires_at->getTimestamp(),
            'session_expires_at' => now()->addMinutes(self::STAFF_VERIFICATION_LIFETIME_MINUTES)->getTimestamp(),
        ]);
    }

    public function verifiedForStaff(
        Request $request,
        User $staff,
        string $type,
        Loan|ReturnBatch $transaction,
    ): ?TransactionConfirmation {
        $verification = $request->session()->get(self::STAFF_SESSION_KEY);
        $transactionId = (int) $transaction->getKey();
        $expectedStatus = $type === 'loan' ? 'diajukan' : 'menunggu_verifikasi';

        if (
            ! is_array($verification)
            || ($verification['staff_id'] ?? null) !== (int) $staff->getKey()
            || ($verification['type'] ?? null) !== $type
            || ($verification['transaction_id'] ?? null) !== $transactionId
            || ($verification['session_expires_at'] ?? 0) <= now()->getTimestamp()
            || $transaction->status !== $expectedStatus
        ) {
            return null;
        }

        $confirmation = $transaction->confirmation()->first();

        if (
            $confirmation === null
            || $confirmation->consumed_at !== null
            || $confirmation->expires_at->isPast()
            || ($verification['confirmation_id'] ?? null) !== (int) $confirmation->getKey()
            || ($verification['confirmation_expires_at'] ?? null) !== $confirmation->expires_at->getTimestamp()
        ) {
            return null;
        }

        return $confirmation;
    }

    public function consume(TransactionConfirmation $confirmation): void
    {
        DB::transaction(function () use ($confirmation): void {
            $lockedConfirmation = TransactionConfirmation::query()
                ->lockForUpdate()
                ->findOrFail($confirmation->getKey());

            if ($lockedConfirmation->consumed_at !== null) {
                return;
            }

            $lockedConfirmation->update([
                'qr_token_hash' => null,
                'qr_token' => null,
                'alternative_code_hash' => null,
                'alternative_code' => null,
                'consumed_at' => now(),
            ]);
        });
    }

    public function forgetStaffVerification(Request $request): void
    {
        $request->session()->forget(self::STAFF_SESSION_KEY);
    }

    private function ensureCurrent(
        ?TransactionConfirmation $confirmation,
        array $transactionKeys,
    ): TransactionConfirmation {
        if (
            $confirmation !== null
            && $confirmation->consumed_at === null
            && $confirmation->expires_at->isFuture()
        ) {
            return $confirmation;
        }

        for ($attempt = 0; $attempt < 20; $attempt++) {
            $qrToken = bin2hex(random_bytes(32));
            $alternativeCode = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $qrTokenHash = hash('sha256', $qrToken);
            $alternativeCodeHash = $this->hashAlternativeCode($alternativeCode);

            if (
                TransactionConfirmation::query()->where('qr_token_hash', $qrTokenHash)->exists()
                || TransactionConfirmation::query()->where('alternative_code_hash', $alternativeCodeHash)->exists()
            ) {
                continue;
            }

            $attributes = [
                ...$transactionKeys,
                'qr_token_hash' => $qrTokenHash,
                'qr_token' => $qrToken,
                'alternative_code_hash' => $alternativeCodeHash,
                'alternative_code' => $alternativeCode,
                'expires_at' => now()->addMinutes(self::TOKEN_LIFETIME_MINUTES),
                'consumed_at' => null,
            ];

            try {
                if ($confirmation === null) {
                    return TransactionConfirmation::query()->create($attributes);
                }

                $confirmation->update($attributes);

                return $confirmation;
            } catch (QueryException $exception) {
                $qrCollision = TransactionConfirmation::query()->where('qr_token_hash', $qrTokenHash)->exists();
                $codeCollision = TransactionConfirmation::query()->where('alternative_code_hash', $alternativeCodeHash)->exists();

                if (! $qrCollision && ! $codeCollision) {
                    throw $exception;
                }
            }
        }

        throw new RuntimeException('Could not generate unique transaction confirmation credentials.');
    }

    private function eligibleConfirmations(string $type): Builder
    {
        $query = TransactionConfirmation::query()
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now());

        return match ($type) {
            'loan' => $query
                ->with('loan')
                ->whereNotNull('loan_id')
                ->whereHas('loan', fn (Builder $loanQuery) => $loanQuery->where('status', 'diajukan')),
            'return' => $query
                ->with('returnBatch')
                ->whereNotNull('return_id')
                ->whereHas('returnBatch', fn (Builder $returnQuery) => $returnQuery->where('status', 'menunggu_verifikasi')),
            default => throw new RuntimeException('Unsupported transaction confirmation type.'),
        };
    }

    private function hashAlternativeCode(string $code): string
    {
        $applicationKey = config('app.key');

        if (! is_string($applicationKey) || $applicationKey === '') {
            throw new RuntimeException('The application encryption key is not configured.');
        }

        return hash_hmac('sha256', $code, $applicationKey);
    }

    private function codeLimiterKey(User $staff, string $ip): string
    {
        return 'transaction-confirmation-code:'.$staff->getKey().':'.hash('sha256', $ip);
    }
}
