<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Loan;
use App\Models\ReturnBatch;
use Illuminate\View\View;

class TransactionController extends Controller
{
    public function index(): View
    {
        return view('admin.transactions.index', [
            'loans' => Loan::query()
                ->with(['borrower:id,name,username', 'staff:id,name'])
                ->withCount('returns')
                ->orderByDesc('requested_at')
                ->orderByDesc('id')
                ->paginate(15, ['*'], 'loans_page'),
            'returnBatches' => ReturnBatch::query()
                ->with(['loan.borrower:id,name,username', 'staff:id,name'])
                ->withCount('items')
                ->orderByDesc('requested_at')
                ->orderByDesc('id')
                ->paginate(15, ['*'], 'returns_page'),
        ]);
    }

    public function showLoan(Loan $loan): View
    {
        $loan->load([
            'borrower:id,name,username',
            'staff:id,name',
            'items.asset:id,name',
            'items.units.assetUnit:id,inventory_code,condition,status',
            'returns.items.loanUnit.assetUnit:id,inventory_code',
        ]);

        return view('admin.transactions.show-loan', [
            'loan' => $loan,
        ]);
    }

    public function showReturn(ReturnBatch $returnBatch): View
    {
        $returnBatch->load([
            'loan.borrower:id,name,username',
            'staff:id,name',
            'items.loanUnit.assetUnit:id,inventory_code',
            'items.loanUnit.loanItem.asset:id,name',
        ]);

        return view('admin.transactions.show-return', [
            'returnBatch' => $returnBatch,
        ]);
    }
}
