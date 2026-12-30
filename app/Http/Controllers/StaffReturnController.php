<?php

namespace App\Http\Controllers;

use App\Http\Requests\RejectReasonRequest;
use App\Http\Requests\VerifyReturnRequest;
use App\Models\ReturnBatch;
use App\Services\LoanWorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class StaffReturnController extends Controller
{
    public function index(): View
    {
        return view('staff.returns.index', [
            'returnBatches' => ReturnBatch::query()
                ->with(['loan.borrower:id,name,username', 'items.loanUnit.assetUnit'])
                ->where('status', 'menunggu_verifikasi')
                ->orderBy('requested_at')
                ->orderBy('id')
                ->paginate(15),
        ]);
    }

    public function show(ReturnBatch $returnBatch): View
    {
        $returnBatch->load([
            'loan.borrower:id,name,username',
            'items.loanUnit.assetUnit',
            'items.loanUnit.loanItem.asset',
        ]);

        return view('staff.returns.show', ['returnBatch' => $returnBatch]);
    }

    public function verify(
        VerifyReturnRequest $request,
        ReturnBatch $returnBatch,
        LoanWorkflowService $workflow,
    ): RedirectResponse {
        $workflow->verifyReturn(
            $returnBatch,
            $request->user(),
            $request->validated('tokens'),
            $request->validated('conditions'),
        );

        return to_route('staff.returns.show', $returnBatch)->with('status', 'Batch pengembalian berhasil diverifikasi.');
    }

    public function reject(
        RejectReasonRequest $request,
        ReturnBatch $returnBatch,
        LoanWorkflowService $workflow,
    ): RedirectResponse {
        $workflow->rejectReturn($returnBatch, $request->user(), $request->validated('reason'));

        return to_route('staff.returns.show', $returnBatch)->with('status', 'Batch ditolak; unit tetap dipinjam.');
    }
}
