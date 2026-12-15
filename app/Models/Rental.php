<?php

namespace App\Models;

use App\Enums\RentalSource;
use App\Enums\RentalStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'code',
    'customer_id',
    'start_date',
    'end_date',
    'status',
    'subtotal',
    'discount',
    'deposit',
    'penalty_total',
    'grand_total',
    'paid_total',
    'notes',
    'source',
    'booking_request_id',
    'created_by',
])]
class Rental extends Model
{
    use SoftDeletes;

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(RentalItem::class);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(RentalReturn::class);
    }

    public function bookingRequest(): BelongsTo
    {
        return $this->belongsTo(BookingRequest::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function members(): HasMany
    {
        return $this->hasMany(RentalMember::class);
    }

    public function share(): HasOne
    {
        return $this->hasOne(RentalShare::class);
    }

    public function earnings(): HasMany
    {
        return $this->hasMany(MemberEarning::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'status' => RentalStatus::class,
            'source' => RentalSource::class,
            'subtotal' => 'integer',
            'discount' => 'integer',
            'deposit' => 'integer',
            'penalty_total' => 'integer',
            'grand_total' => 'integer',
            'paid_total' => 'integer',
        ];
    }
}
