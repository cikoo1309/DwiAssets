<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTransactionConfirmationLookupRequest;
use App\Services\TransactionConfirmationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class StaffTransactionConfirmationController extends Controller
{
    public function create(): View
    {
        return view('staff.confirmations.create');
    }

    public function store(
        StoreTransactionConfirmationLookupRequest $request,
        TransactionConfirmationService $confirmations,
    ): RedirectResponse {
        $validated = $request->validated();
        $type = $validated['type'];

        $confirmation = isset($validated['qr_token'])
            ? $confirmations->findByQrToken($type, $validated['qr_token'])
            : $confirmations->findByAlternativeCode(
                $type,
                $validated['alternative_code'],
                $request->user(),
                $request->ip() ?? 'unknown',
            );

        if ($type === 'loan') {
            $loan = $confirmation->loan;
            abort_if($loan === null, 404);
            $confirmations->rememberForStaff($request, $request->user(), $type, $confirmation);

            return to_route('staff.loans.show', $loan)
                ->with('status', 'QR transaksi valid. Periksa rincian sebelum memproses pengajuan.');
        }

        $returnBatch = $confirmation->returnBatch;
        abort_if($returnBatch === null, 404);
        $confirmations->rememberForStaff($request, $request->user(), $type, $confirmation);

        return to_route('staff.returns.show', $returnBatch)
            ->with('status', 'QR transaksi valid. Periksa unit yang dikembalikan sebelum memproses batch.');
    }
}
