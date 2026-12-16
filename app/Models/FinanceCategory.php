<?php

namespace App\Models;

use App\Enums\FinanceCategoryType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'type', 'is_system', 'affects_profit', 'allow_manual', 'is_active'])]
class FinanceCategory extends Model
{
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    protected function casts(): array
    {
        return [
            'type' => FinanceCategoryType::class,
            'is_system' => 'boolean',
            'affects_profit' => 'boolean',
            'allow_manual' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
