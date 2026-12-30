<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetUnit;
use App\Models\Category;
use App\Services\ActivityLogger;
use App\Services\MySqlRoutineCaller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class InventoryController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')],
            'asset_id' => ['nullable', 'integer', Rule::exists('assets', 'id')],
            'status' => ['nullable', Rule::in(['tersedia', 'dipinjam', 'nonaktif'])],
            'condition' => ['nullable', Rule::in(['baik', 'rusak', 'hilang'])],
        ]);
        $search = trim($filters['search'] ?? '');

        return view('admin.inventory.index', [
            'categories' => Category::query()->orderBy('name')->orderBy('id')->paginate(10, ['*'], 'categories_page'),
            'assets' => Asset::query()->with('category:id,name')->orderBy('name')->orderBy('id')->paginate(10, ['*'], 'assets_page'),
            'units' => AssetUnit::query()
                ->with('asset:id,name')
                ->when($search !== '', function (Builder $query) use ($search): void {
                    $query->where(function (Builder $searchQuery) use ($search): void {
                        $searchQuery->where('inventory_code', 'like', "%{$search}%")
                            ->orWhereHas('asset', fn (Builder $assetQuery) => $assetQuery->where('name', 'like', "%{$search}%"));
                    });
                })
                ->when($filters['category_id'] ?? null, fn (Builder $query, string $categoryId) => $query->whereHas(
                    'asset',
                    fn (Builder $assetQuery) => $assetQuery->where('category_id', $categoryId),
                ))
                ->when($filters['asset_id'] ?? null, fn (Builder $query, string $assetId) => $query->where('asset_id', $assetId))
                ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
                ->when($filters['condition'] ?? null, fn (Builder $query, string $condition) => $query->where('condition', $condition))
                ->orderBy('inventory_code')
                ->orderBy('id')
                ->paginate(10, ['*'], 'units_page')
                ->withQueryString(),
            'activeCategories' => Category::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'allCategories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'activeAssets' => Asset::query()->where('active', true)->orderBy('name')->get(['id', 'name']),
            'allAssets' => Asset::query()->orderBy('name')->get(['id', 'name']),
            'filters' => $filters,
            'search' => $search,
        ]);
    }

    public function storeCategory(Request $request, ActivityLogger $activityLogger): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50', 'unique:categories,name'],
            'description' => ['nullable', 'string'],
            'active' => ['sometimes', 'boolean'],
        ]);

        DB::transaction(function () use ($validated, $request, $activityLogger): void {
            $category = Category::create($validated + ['active' => true]);
            $activityLogger->record($request->user(), 'category.created', $category, 'Kategori inventaris dibuat.');
        });

        return to_route('admin.inventory.index')->with('status', 'Kategori berhasil ditambahkan.');
    }

    public function updateCategory(
        Request $request,
        Category $category,
        ActivityLogger $activityLogger,
    ): RedirectResponse {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique('categories', 'name')->ignore($category)],
            'description' => ['nullable', 'string'],
            'active' => ['required', 'boolean'],
        ]);

        DB::transaction(function () use ($category, $validated, $request, $activityLogger): void {
            $category->update($validated);
            $activityLogger->record($request->user(), 'category.updated', $category, 'Data kategori diperbarui.');
        });

        return to_route('admin.inventory.index')->with('status', 'Kategori berhasil diperbarui.');
    }

    public function storeAsset(Request $request, ActivityLogger $activityLogger): RedirectResponse
    {
        $validated = $request->validate([
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->where('active', true)],
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
            'active' => ['sometimes', 'boolean'],
        ]);

        DB::transaction(function () use ($validated, $request, $activityLogger): void {
            $asset = Asset::create($validated + ['active' => true]);
            $activityLogger->record($request->user(), 'asset.created', $asset, 'Master alat dibuat.');
        });

        return to_route('admin.inventory.index')->with('status', 'Master alat berhasil ditambahkan.');
    }

    public function updateAsset(
        Request $request,
        Asset $asset,
        ActivityLogger $activityLogger,
    ): RedirectResponse {
        $validated = $request->validate([
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
            'active' => ['required', 'boolean'],
        ]);

        DB::transaction(function () use ($asset, $validated, $request, $activityLogger): void {
            $asset->update($validated);
            $activityLogger->record($request->user(), 'asset.updated', $asset, 'Data master alat diperbarui.');
        });

        return to_route('admin.inventory.index')->with('status', 'Master alat berhasil diperbarui.');
    }

    public function storeUnit(Request $request, ActivityLogger $activityLogger): RedirectResponse
    {
        $validated = $request->validate([
            'asset_id' => ['required', 'integer', Rule::exists('assets', 'id')->where('active', true)],
            'inventory_code' => ['required', 'string', 'max:30', 'unique:asset_units,inventory_code'],
            'notes' => ['nullable', 'string'],
        ]);

        DB::transaction(function () use ($validated, $request, $activityLogger): void {
            $unit = AssetUnit::create([
                ...$validated,
                'qr_token' => (string) Str::uuid(),
                'condition' => 'baik',
                'status' => 'tersedia',
            ]);

            $activityLogger->record($request->user(), 'unit.created', $unit, 'Unit inventaris dibuat.');
        });

        return to_route('admin.inventory.index')->with('status', 'Unit inventaris berhasil ditambahkan.');
    }

    public function updateUnit(
        Request $request,
        AssetUnit $unit,
        ActivityLogger $activityLogger,
        MySqlRoutineCaller $routineCaller,
    ): RedirectResponse {
        $validated = $request->validate([
            'condition' => ['required', Rule::in(['baik', 'rusak', 'hilang'])],
            'status' => ['required', Rule::in(['tersedia', 'nonaktif'])],
            'notes' => ['nullable', 'string'],
        ]);

        if ($routineCaller->supportsStoredProcedures()) {
            $routineCaller->call(
                'CALL sp_koreksi_unit(?, ?, ?, ?, ?, ?)',
                [
                    $unit->getKey(),
                    $request->user()->getKey(),
                    $validated['condition'],
                    $validated['status'],
                    $validated['notes'] ?? null,
                    now()->format('Y-m-d H:i:s'),
                ],
                'status',
            );
        } else {
            DB::transaction(function () use ($unit, $validated, $request, $activityLogger): void {
                $lockedUnit = AssetUnit::query()->lockForUpdate()->findOrFail($unit->getKey());
                $hasActiveLoan = $lockedUnit->status === 'dipinjam'
                    || $lockedUnit->loanUnits()->whereIn('status', ['dipinjam', 'menunggu_verifikasi'])->exists();

                if ($hasActiveLoan) {
                    throw ValidationException::withMessages([
                        'status' => 'Unit yang masih terkait peminjaman aktif tidak dapat dikoreksi.',
                    ]);
                }

                if ($validated['condition'] !== 'baik' && $validated['status'] !== 'nonaktif') {
                    throw ValidationException::withMessages([
                        'status' => 'Unit rusak atau hilang harus berstatus nonaktif.',
                    ]);
                }

                if ($validated['condition'] === 'hilang' && blank($validated['notes'] ?? null)) {
                    throw ValidationException::withMessages([
                        'notes' => 'Alasan atau catatan wajib diisi untuk unit yang dinyatakan hilang.',
                    ]);
                }

                $lockedUnit->update($validated);
                $activityLogger->record($request->user(), 'unit.updated', $lockedUnit, 'Kondisi atau status unit diperbarui.');
            });
        }

        return to_route('admin.inventory.index')->with('status', 'Unit inventaris berhasil diperbarui.');
    }
}
