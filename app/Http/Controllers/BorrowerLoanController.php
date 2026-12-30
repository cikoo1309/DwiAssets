<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLoanRequest;
use App\Models\Asset;
use App\Models\Loan;
use App\Services\LoanWorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BorrowerLoanController extends Controller
{
    public function index(Request $request): View
    {
        return view('loans.index', [
            'loans' => Loan::query()
                ->whereBelongsTo($request->user(), 'borrower')
                ->with('items.asset')
                ->withCount('returns')
                ->orderByDesc('requested_at')
                ->orderByDesc('id')
                ->paginate(15),
        ]);
    }

    public function create(): View
    {
        $assets = Asset::query()
            ->with('category:id,name')
            ->withCount([
                'units as available_units_count' => fn ($query) => $query
                    ->where('status', 'tersedia')
                    ->where('condition', 'baik'),
            ])
            ->where('active', true)
            ->whereHas('category', fn ($query) => $query->where('active', true))
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        return view('loans.create', ['assets' => $assets]);
    }

    public function store(StoreLoanRequest $request, LoanWorkflowService $workflow): RedirectResponse
    {
        $loan = $workflow->createLoanRequest(
            $request->user(),
            $request->validated('items'),
            $request->validated('due_date'),
        );

        return to_route('borrower.loans.show', $loan)
            ->with('status', 'Pengajuan peminjaman berhasil dikirim dan belum mereservasi stok.');
    }

    public function cancel(Request $request, Loan $loan, LoanWorkflowService $workflow): RedirectResponse
    {
        $workflow->cancelLoanRequest($loan, $request->user());

        return to_route('borrower.loans.show', $loan)
            ->with('status', 'Pengajuan peminjaman berhasil dibatalkan.');
    }

    public function show(Request $request, Loan $loan): View
    {
        abort_unless((int) $loan->borrower_id === (int) $request->user()->getKey(), 404);

        $loan->load([
            'items.asset',
            'items.units.assetUnit',
            'returns.items.loanUnit.assetUnit',
        ]);

        return view('loans.show', ['loan' => $loan]);
    }
}
