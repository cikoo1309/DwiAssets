<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'borrower_id',
    'staff_id',
    'requested_at',
    'loan_date',
    'due_date',
    'status',
    'rejection_reason',
    'approved_at',
])]
class Loan extends Model
{
    protected function casts(): array
    {
        return [
            'requested_at' => 'datetime',
            'loan_date' => 'date',
            'due_date' => 'date',
            'approved_at' => 'datetime',
        ];
    }

    public function borrower(): BelongsTo
    {
        return $this->belongsTo(User::class, 'borrower_id');
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(LoanItem::class);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(ReturnBatch::class);
    }

    public function confirmation(): HasOne
    {
        return $this->hasOne(TransactionConfirmation::class);
    }
}
