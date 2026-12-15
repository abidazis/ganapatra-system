<?php

namespace App\Models;

use App\Enums\BookingRequestStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'name',
    'phone',
    'email',
    'product_id',
    'start_date',
    'end_date',
    'qty_note',
    'message',
    'status',
    'converted_rental_id',
    'ip',
    'user_agent',
])]
class BookingRequest extends Model
{
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function convertedRental(): BelongsTo
    {
        return $this->belongsTo(Rental::class, 'converted_rental_id');
    }

    protected function casts(): array
    {
        return [
            'status' => BookingRequestStatus::class,
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }
}
