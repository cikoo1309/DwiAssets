<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['asset_id', 'inventory_code', 'qr_token', 'condition', 'status', 'notes'])]
class AssetUnit extends Model
{
    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function loanUnits(): HasMany
    {
        return $this->hasMany(LoanUnit::class);
    }
}
