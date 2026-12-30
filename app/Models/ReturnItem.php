<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'return_id',
    'loan_unit_id',
    'borrower_scanned_at',
    'staff_scanned_at',
    'returned_condition',
    'actual_return_date',
    'late_days',
    'fine_rate_snapshot',
    'fine_amount',
    'notes',
])]
class ReturnItem extends Model
{
    protected function casts(): array
    {
        return [
            'borrower_scanned_at' => 'datetime',
            'staff_scanned_at' => 'datetime',
            'actual_return_date' => 'date',
            'late_days' => 'integer',
            'fine_rate_snapshot' => 'integer',
            'fine_amount' => 'integer',
        ];
    }

    public function returnBatch(): BelongsTo
    {
        return $this->belongsTo(ReturnBatch::class, 'return_id');
    }

    public function loanUnit(): BelongsTo
    {
        return $this->belongsTo(LoanUnit::class);
    }
}
