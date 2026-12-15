<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'rental_id',
    'product_variant_id',
    'qty',
    'price_per_day',
    'days',
    'line_total',
])]
class RentalItem extends Model
{
    public function rental(): BelongsTo
    {
        return $this->belongsTo(Rental::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'price_per_day' => 'integer',
            'days' => 'integer',
            'line_total' => 'integer',
        ];
    }
}
