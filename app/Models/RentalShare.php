<?php

namespace App\Models;

use App\Enums\ShareStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'rental_id',
    'base_amount',
    'pct_referrer',
    'pct_preparer',
    'pct_kas',
    'amount_referrer',
    'amount_preparer',
    'amount_kas',
    'status',
    'confirmed_at',
])]
class RentalShare extends Model
{
    public function rental(): BelongsTo
    {
        return $this->belongsTo(Rental::class);
    }

    public function earnings(): HasMany
    {
        return $this->hasMany(MemberEarning::class);
    }

    protected function casts(): array
    {
        return [
            'base_amount' => 'integer',
            'pct_referrer' => 'decimal:2',
            'pct_preparer' => 'decimal:2',
            'pct_kas' => 'decimal:2',
            'amount_referrer' => 'integer',
            'amount_preparer' => 'integer',
            'amount_kas' => 'integer',
            'status' => ShareStatus::class,
            'confirmed_at' => 'datetime',
        ];
    }
}
