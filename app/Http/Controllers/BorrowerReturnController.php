<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreReturnRequest;
use App\Models\Loan;
use App\Services\LoanWorkflowService;
use Illuminate\Http\RedirectResponse;

class BorrowerReturnController extends Controller
{
    public function store(
        StoreReturnRequest $request,
        Loan $loan,
        LoanWorkflowService $workflow,
    ): RedirectResponse {
        $returnBatch = $workflow->requestReturn($loan, $request->user(), $request->validated('tokens'));

        return to_route('borrower.loans.show', $loan)
            ->with('status', "Batch pengembalian #{$returnBatch->getKey()} menunggu verifikasi petugas.");
    }
}
