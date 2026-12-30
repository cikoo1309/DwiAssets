<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\Category;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AssetCatalogController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'integer', 'exists:categories,id'],
        ]);

        $assets = Asset::query()
            ->with('category:id,name')
            ->withCount([
                'units as available_units_count' => fn (Builder $query) => $query
                    ->where('status', 'tersedia')
                    ->where('condition', 'baik'),
            ])
            ->where('active', true)
            ->whereHas('category', fn (Builder $query) => $query->where('active', true))
            ->when(
                $validated['search'] ?? null,
                fn (Builder $query, string $search) => $query->where('name', 'like', '%'.$search.'%')
            )
            ->when(
                $validated['category'] ?? null,
                fn (Builder $query, int $categoryId) => $query->where('category_id', $categoryId)
            )
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(12)
            ->withQueryString();

        return view('assets.index', [
            'assets' => $assets,
            'categories' => Category::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
