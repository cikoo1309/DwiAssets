<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StaffReportFilterRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->hasRole('petugas') ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date'],
            'to' => [
                'nullable',
                'date',
                Rule::when($this->filled('from'), ['after_or_equal:from']),
            ],
            'status' => [
                'nullable',
                Rule::in([
                    'diajukan',
                    'dipinjam',
                    'sebagian_dikembalikan',
                    'dikembalikan',
                    'ditolak',
                    'dibatalkan',
                    'kedaluwarsa',
                    'perlu_penyelesaian',
                ]),
            ],
            'borrower' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'asset_id' => ['nullable', 'integer', 'exists:assets,id'],
        ];
    }
}
