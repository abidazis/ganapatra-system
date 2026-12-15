<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'name',
    'institution',
    'phone',
    'email',
    'address',
    'id_card_no',
    'notes',
])]
class Customer extends Model
{
    use SoftDeletes;

    public function rentals(): HasMany
    {
        return $this->hasMany(Rental::class);
    }

    public function maskedIdCardNo(): ?string
    {
        if (! $this->id_card_no) {
            return null;
        }

        $value = (string) $this->id_card_no;
        $lastFour = mb_substr($value, -4);

        return '**** **** **** '.$lastFour;
    }

    protected function casts(): array
    {
        return [
            'id_card_no' => 'encrypted',
        ];
    }
}
