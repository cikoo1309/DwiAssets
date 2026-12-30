<?php

namespace App\Http\Requests;

use App\Models\Asset;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreLoanRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->hasRole('peminjam') ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'due_date' => ['required', 'date', 'after_or_equal:today'],
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $items = $this->input('items');

                if (! is_array($items) || $validator->errors()->has('items')) {
                    return;
                }

                $quantities = [];

                foreach ($items as $assetId => $quantity) {
                    if ($validator->errors()->has("items.{$assetId}") || ! is_numeric($quantity) || (int) $quantity <= 0) {
                        continue;
                    }

                    $quantities[(int) $assetId] = (int) $quantity;
                }

                if ($quantities === []) {
                    $validator->errors()->add('items', 'Pilih setidaknya satu alat dengan jumlah lebih dari nol.');

                    return;
                }

                $assets = Asset::query()
                    ->withCount([
                        'units as available_units_count' => fn ($query) => $query
                            ->where('status', 'tersedia')
                            ->where('condition', 'baik'),
                    ])
                    ->where('active', true)
                    ->whereHas('category', fn ($query) => $query->where('active', true))
                    ->whereIn('id', array_keys($quantities))
                    ->get()
                    ->keyBy('id');

                foreach ($quantities as $assetId => $quantity) {
                    $asset = $assets->get($assetId);

                    if ($asset === null) {
                        $validator->errors()->add("items.{$assetId}", 'Alat tidak aktif atau tidak tersedia.');

                        continue;
                    }

                    if ($quantity > $asset->available_units_count) {
                        $validator->errors()->add("items.{$assetId}", 'Jumlah melebihi stok tersedia saat ini.');
                    }
                }
            },
        ];
    }
}
