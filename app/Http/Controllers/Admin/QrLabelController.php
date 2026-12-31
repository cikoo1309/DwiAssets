<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AssetUnit;
use App\Services\QrCodeRenderer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class QrLabelController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $search = trim($validated['search'] ?? '');

        $units = AssetUnit::query()
            ->with('asset:id,name')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where('inventory_code', 'like', "%{$search}%")
                    ->orWhereHas('asset', fn (Builder $assetQuery) => $assetQuery->where('name', 'like', "%{$search}%"));
            })
            ->orderBy('inventory_code')
            ->paginate(25)
            ->withQueryString();

        return view('admin.qr-labels.index', [
            'units' => $units,
            'search' => $search,
        ]);
    }

    public function printLabels(Request $request, QrCodeRenderer $qrCodeRenderer): View
    {
        $validated = $request->validate([
            'unit_ids' => ['required', 'array', 'min:1'],
            'unit_ids.*' => ['required', 'integer', 'distinct', Rule::exists('asset_units', 'id')],
        ]);
        $unitIds = array_map('intval', $validated['unit_ids']);
        $units = AssetUnit::query()
            ->with('asset:id,name')
            ->whereKey($unitIds)
            ->orderBy('inventory_code')
            ->get();

        abort_if($units->count() !== count($unitIds), 404);

        $labels = $units->map(function (AssetUnit $unit) use ($qrCodeRenderer): array {
            return [
                'inventoryCode' => $unit->inventory_code,
                'assetName' => $unit->asset->name,
                'qrDataUri' => $qrCodeRenderer->dataUri($unit->qr_token),
            ];
        });

        return view('admin.qr-labels.print', [
            'labels' => $labels,
        ]);
    }
}
