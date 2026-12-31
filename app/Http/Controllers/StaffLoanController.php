<?php

namespace App\Http\Controllers;

use App\Http\Requests\RejectReasonRequest;
use App\Http\Requests\StoreHandoffRequest;
use App\Models\Loan;
use App\Services\LoanWorkflowService;
use App\Services\TransactionConfirmationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StaffLoanController extends Controller
{
    public function index(): View
    {
        return view('staff.loans.index', [
            'loans' => Loan::query()
                ->where('status', 'diajukan')
                ->orderBy('requested_at')
                ->orderBy('id')
                ->paginate(15),
        ]);
    }

    public function show(Request $request, Loan $loan, TransactionConfirmationService $confirmations): View
    {
        $loan->load([
            'borrower:id,name,username',
            'staff:id,name',
            'items.asset',
            'items.units.assetUnit',
            'returns.borrower:id,name',
            'returns.items.loanUnit.assetUnit',
            'confirmation',
        ]);

        $canConfirm = $confirmations->verifiedForStaff($request, $request->user(), 'loan', $loan) !== null;

        if ($loan->status === 'diajukan' && ! $canConfirm) {
            return view('staff.confirmations.required');
        }

        return view('staff.loans.show', ['loan' => $loan, 'canConfirm' => $canConfirm]);
    }

    public function approve(
        StoreHandoffRequest $request,
        Loan $loan,
        LoanWorkflowService $workflow,
        TransactionConfirmationService $confirmations,
    ): RedirectResponse {
        $confirmation = $confirmations->verifiedForStaff($request, $request->user(), 'loan', $loan);
        abort_unless($confirmation !== null, 403, 'Validasi QR transaksi petugas diperlukan.');

        $handedOver = $workflow->handoffLoan($loan, $request->user(), $request->validated('tokens'));
        $confirmations->consume($confirmation);
        $confirmations->forgetStaffVerification($request);

        return to_route('staff.loans.show', $loan)->with(
            'status',
            $handedOver
                ? 'Serah terima berhasil dicatat.'
                : 'Pengajuan kedaluwarsa karena tidak diproses pada hari pengajuan.',
        );
    }

    public function reject(
        RejectReasonRequest $request,
        Loan $loan,
        LoanWorkflowService $workflow,
        TransactionConfirmationService $confirmations,
    ): RedirectResponse {
        $confirmation = $confirmations->verifiedForStaff($request, $request->user(), 'loan', $loan);
        abort_unless($confirmation !== null, 403, 'Validasi QR transaksi petugas diperlukan.');

        $rejected = $workflow->rejectLoan($loan, $request->user(), $request->validated('reason'));
        $confirmations->consume($confirmation);
        $confirmations->forgetStaffVerification($request);

        return to_route('staff.loans.show', $loan)->with(
            'status',
            $rejected
                ? 'Pengajuan peminjaman ditolak.'
                : 'Pengajuan kedaluwarsa karena tidak diproses pada hari pengajuan.',
        );
    }
}
