<?php

namespace App\Http\Controllers;

use App\Http\Requests\StaffReportFilterRequest;
use App\Models\Asset;
use App\Models\Category;
use App\Models\Loan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;

class StaffReportController extends Controller
{
    public function index(StaffReportFilterRequest $request): View
    {
        $filters = $request->validated();
        $loans = Loan::query()
            ->with([
                'borrower:id,name,username',
                'items.asset.category',
                'items.units.assetUnit',
                'items.units.returnItems.returnBatch',
            ])
            ->when($filters['from'] ?? null, function (Builder $query, string $from): void {
                $query->where(function (Builder $query) use ($from): void {
                    $query->whereDate('loan_date', '>=', $from)
                        ->orWhere(function (Builder $query) use ($from): void {
                            $query->whereNull('loan_date')->whereDate('requested_at', '>=', $from);
                        });
                });
            })
            ->when($filters['to'] ?? null, function (Builder $query, string $to): void {
                $query->where(function (Builder $query) use ($to): void {
                    $query->whereDate('loan_date', '<=', $to)
                        ->orWhere(function (Builder $query) use ($to): void {
                            $query->whereNull('loan_date')->whereDate('requested_at', '<=', $to);
                        });
                });
            })
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filters['borrower'] ?? null, function (Builder $query, string $borrower): void {
                $query->whereHas('borrower', function (Builder $query) use ($borrower): void {
                    $query->where('name', 'like', "%{$borrower}%")
                        ->orWhere('username', 'like', "%{$borrower}%");
                });
            })
            ->when(
                ($filters['category_id'] ?? null) || ($filters['asset_id'] ?? null),
                function (Builder $query) use ($filters): void {
                    $query->whereHas('items', function (Builder $query) use ($filters): void {
                        $query->when($filters['asset_id'] ?? null, fn (Builder $query, int $assetId) => $query->where('asset_id', $assetId))
                            ->when(
                                $filters['category_id'] ?? null,
                                fn (Builder $query, int $categoryId) => $query->whereHas(
                                    'asset',
                                    fn (Builder $query) => $query->where('category_id', $categoryId),
                                ),
                            );
                    });
                },
            )
            ->orderByDesc('requested_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('staff.reports.index', [
            'loans' => $loans,
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'assets' => Asset::query()->with('category:id,name')->orderBy('name')->get(['id', 'category_id', 'name']),
            'filters' => $filters,
        ]);
    }
}
