<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'number',
    'rental_id',
    'issue_date',
    'due_date',
    'total',
    'paid',
    'status',
])]
class Invoice extends Model
{
    public function rental(): BelongsTo
    {
        return $this->belongsTo(Rental::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function remaining(): int
    {
        return max(0, (int) $this->total - (int) $this->paid);
    }

    public function isOverdue(): bool
    {
        return in_array($this->status, [InvoiceStatus::Unpaid, InvoiceStatus::Partial], true)
            && $this->due_date !== null
            && $this->due_date->lt(now()->startOfDay());
    }

    protected function casts(): array
    {
        return [
            'issue_date' => 'date',
            'due_date' => 'date',
            'total' => 'integer',
            'paid' => 'integer',
            'status' => InvoiceStatus::class,
        ];
    }
}
