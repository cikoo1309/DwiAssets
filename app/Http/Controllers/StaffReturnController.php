<?php

namespace App\Http\Controllers;

use App\Http\Requests\RejectReasonRequest;
use App\Http\Requests\VerifyReturnRequest;
use App\Models\ReturnBatch;
use App\Services\LoanWorkflowService;
use App\Services\TransactionConfirmationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StaffReturnController extends Controller
{
    public function index(): View
    {
        return view('staff.returns.index', [
            'returnBatches' => ReturnBatch::query()
                ->where('status', 'menunggu_verifikasi')
                ->orderBy('requested_at')
                ->orderBy('id')
                ->paginate(15),
        ]);
    }

    public function show(
        Request $request,
        ReturnBatch $returnBatch,
        TransactionConfirmationService $confirmations,
    ): View {
        $returnBatch->load([
            'loan.borrower:id,name,username',
            'items.loanUnit.assetUnit',
            'items.loanUnit.loanItem.asset',
            'confirmation',
        ]);

        $canConfirm = $confirmations->verifiedForStaff($request, $request->user(), 'return', $returnBatch) !== null;

        if ($returnBatch->status === 'menunggu_verifikasi' && ! $canConfirm) {
            return view('staff.confirmations.required');
        }

        return view('staff.returns.show', ['returnBatch' => $returnBatch, 'canConfirm' => $canConfirm]);
    }

    public function verify(
        VerifyReturnRequest $request,
        ReturnBatch $returnBatch,
        LoanWorkflowService $workflow,
        TransactionConfirmationService $confirmations,
    ): RedirectResponse {
        $confirmation = $confirmations->verifiedForStaff($request, $request->user(), 'return', $returnBatch);
        abort_unless($confirmation !== null, 403, 'Validasi QR transaksi petugas diperlukan.');

        $workflow->verifyReturn(
            $returnBatch,
            $request->user(),
            $request->validated('tokens'),
            $request->validated('conditions'),
        );
        $confirmations->consume($confirmation);
        $confirmations->forgetStaffVerification($request);

        return to_route('staff.returns.show', $returnBatch)->with('status', 'Batch pengembalian berhasil diverifikasi.');
    }

    public function reject(
        RejectReasonRequest $request,
        ReturnBatch $returnBatch,
        LoanWorkflowService $workflow,
        TransactionConfirmationService $confirmations,
    ): RedirectResponse {
        $confirmation = $confirmations->verifiedForStaff($request, $request->user(), 'return', $returnBatch);
        abort_unless($confirmation !== null, 403, 'Validasi QR transaksi petugas diperlukan.');

        $workflow->rejectReturn($returnBatch, $request->user(), $request->validated('reason'));
        $confirmations->consume($confirmation);
        $confirmations->forgetStaffVerification($request);

        return to_route('staff.returns.show', $returnBatch)->with('status', 'Batch ditolak; unit tetap dipinjam.');
    }
}
