<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'loan_id',
    'return_id',
    'qr_token_hash',
    'qr_token',
    'alternative_code_hash',
    'alternative_code',
    'expires_at',
    'consumed_at',
])]
class TransactionConfirmation extends Model
{
    protected $hidden = [
        'qr_token_hash',
        'qr_token',
        'alternative_code_hash',
        'alternative_code',
    ];

    protected function casts(): array
    {
        return [
            'qr_token' => 'encrypted',
            'alternative_code' => 'encrypted',
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
        ];
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    public function returnBatch(): BelongsTo
    {
        return $this->belongsTo(ReturnBatch::class, 'return_id');
    }
}
