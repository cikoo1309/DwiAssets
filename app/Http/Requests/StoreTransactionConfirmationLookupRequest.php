<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreTransactionConfirmationLookupRequest extends FormRequest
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
            'type' => ['required', Rule::in(['loan', 'return'])],
            'qr_token' => ['nullable', 'string', 'size:64', 'regex:/\A[a-f0-9]{64}\z/i'],
            'alternative_code' => ['nullable', 'string', 'regex:/\A[0-9]{6}\z/'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $hasQrToken = is_string($this->input('qr_token')) && $this->input('qr_token') !== '';
                $hasAlternativeCode = is_string($this->input('alternative_code')) && $this->input('alternative_code') !== '';

                if ($hasQrToken === $hasAlternativeCode) {
                    $validator->errors()->add('qr_token', 'Pindai QR atau masukkan satu kode alternatif 6 digit.');
                }
            },
        ];
    }
}
