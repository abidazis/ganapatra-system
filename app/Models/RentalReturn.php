<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'rental_id',
    'returned_at',
    'condition_notes',
    'late_days',
    'penalty_amount',
    'received_by',
])]
class RentalReturn extends Model
{
    public function rental(): BelongsTo
    {
        return $this->belongsTo(Rental::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    protected function casts(): array
    {
        return [
            'returned_at' => 'datetime',
            'late_days' => 'integer',
            'penalty_amount' => 'integer',
        ];
    }
}
