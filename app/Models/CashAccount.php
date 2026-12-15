<?php

namespace App\Models;

use App\Enums\CashAccountType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'type', 'account_number', 'opening_balance', 'is_active'])]
class CashAccount extends Model
{
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function incomingTransfers(): HasMany
    {
        return $this->hasMany(Transaction::class, 'transfer_account_id');
    }

    protected function casts(): array
    {
        return [
            'type' => CashAccountType::class,
            'opening_balance' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
