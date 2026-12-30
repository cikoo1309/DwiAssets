<?php

namespace App\Http\Controllers;

use App\Models\LoanUnit;
use App\Services\LoanWorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LoanUnitLossController extends Controller
{
    public function index(): View
    {
        return view('loan-units.lost.index', [
            'loanUnits' => LoanUnit::query()
                ->with([
                    'assetUnit:id,inventory_code',
                    'loanItem.asset:id,name',
                    'loanItem.loan:id,borrower_id,due_date,status',
                    'loanItem.loan.borrower:id,name,username',
                ])
                ->where('status', 'dipinjam')
                ->whereHas('loanItem.loan', fn ($query) => $query->whereIn('status', [
                    'dipinjam',
                    'sebagian_dikembalikan',
                    'perlu_penyelesaian',
                ]))
                ->orderByDesc('handed_over_at')
                ->orderByDesc('id')
                ->paginate(25),
        ]);
    }

    public function store(Request $request, LoanUnit $loanUnit, LoanWorkflowService $workflow): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $workflow->markUnitLost($loanUnit, $request->user(), $validated['reason']);

        return to_route('loan-units.lost.index')
            ->with('status', 'Unit '.$loanUnit->assetUnit()->value('inventory_code').' berhasil dicatat sebagai hilang.');
    }
}
