<?php

namespace App\Http\Controllers;

use App\Http\Requests\RejectReasonRequest;
use App\Http\Requests\StoreHandoffRequest;
use App\Models\Loan;
use App\Services\LoanWorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class StaffLoanController extends Controller
{
    public function index(): View
    {
        return view('staff.loans.index', [
            'loans' => Loan::query()
                ->with(['borrower:id,name,username', 'items.asset:id,name'])
                ->where('status', 'diajukan')
                ->orderBy('requested_at')
                ->orderBy('id')
                ->paginate(15),
        ]);
    }

    public function show(Loan $loan): View
    {
        $loan->load([
            'borrower:id,name,username',
            'staff:id,name',
            'items.asset',
            'items.units.assetUnit',
            'returns.borrower:id,name',
            'returns.items.loanUnit.assetUnit',
        ]);

        return view('staff.loans.show', ['loan' => $loan]);
    }

    public function approve(
        StoreHandoffRequest $request,
        Loan $loan,
        LoanWorkflowService $workflow,
    ): RedirectResponse {
        $handedOver = $workflow->handoffLoan($loan, $request->user(), $request->validated('tokens'));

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
    ): RedirectResponse {
        $rejected = $workflow->rejectLoan($loan, $request->user(), $request->validated('reason'));

        return to_route('staff.loans.show', $loan)->with(
            'status',
            $rejected
                ? 'Pengajuan peminjaman ditolak.'
                : 'Pengajuan kedaluwarsa karena tidak diproses pada hari pengajuan.',
        );
    }
}
