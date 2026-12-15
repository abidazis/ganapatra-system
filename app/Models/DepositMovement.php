<?php

namespace App\Models;

use App\Enums\DepositMovementType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'rental_id',
    'type',
    'amount',
    'method',
    'cash_account_id',
    'moved_at',
    'proof_path',
    'note',
    'payment_id',
    'transaction_id',
    'voided_at',
    'voided_by',
    'void_reason',
    'created_by',
])]
class DepositMovement extends Model
{
    public function rental(): BelongsTo
    {
        return $this->belongsTo(Rental::class);
    }

    public function cashAccount(): BelongsTo
    {
        return $this->belongsTo(CashAccount::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function scopeNotVoided($query)
    {
        return $query->whereNull('voided_at');
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    protected function casts(): array
    {
        return [
            'type' => DepositMovementType::class,
            'amount' => 'integer',
            'moved_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }
}
