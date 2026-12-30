<?php

namespace App\Http\Controllers;

use App\Models\AssetUnit;
use App\Models\Loan;
use App\Models\ReturnBatch;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function show(Request $request): View
    {
        $user = $request->user();
        $loanQuery = Loan::query();

        if ($user->role === 'peminjam') {
            $loanQuery->whereBelongsTo($user, 'borrower');
        }

        return view('dashboard', [
            'availableUnits' => AssetUnit::query()
                ->where('status', 'tersedia')
                ->where('condition', 'baik')
                ->count(),
            'borrowedUnits' => AssetUnit::query()->where('status', 'dipinjam')->count(),
            'pendingLoans' => (clone $loanQuery)->where('status', 'diajukan')->count(),
            'activeLoans' => (clone $loanQuery)->whereIn('status', [
                'dipinjam',
                'sebagian_dikembalikan',
                'perlu_penyelesaian',
            ])->count(),
            'pendingReturns' => $user->role === 'peminjam'
                ? (clone $loanQuery)->whereHas('returns', fn ($query) => $query->where('status', 'menunggu_verifikasi'))->count()
                : ReturnBatch::query()->where('status', 'menunggu_verifikasi')->count(),
        ]);
    }
}
