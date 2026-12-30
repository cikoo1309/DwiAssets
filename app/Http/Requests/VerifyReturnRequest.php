<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class VerifyReturnRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $tokens = $this->input('tokens');

        if (is_string($tokens)) {
            $tokens = array_values(array_filter(
                preg_split('/[\s,]+/', trim($tokens)) ?: [],
                fn (string $token) => $token !== '',
            ));

            $this->merge(['tokens' => $tokens]);
        }
    }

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
            'tokens' => ['required', 'array', 'min:1'],
            'tokens.*' => ['required', 'string', 'uuid', 'distinct'],
            'conditions' => ['required', 'array', 'min:1'],
            'conditions.*' => ['required', Rule::in(['baik', 'rusak'])],
        ];
    }
}
