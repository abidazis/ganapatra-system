<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'user_id',
    'name',
    'position',
    'phone',
    'bank_name',
    'bank_account_no',
    'bank_account_name',
    'is_active',
])]
class Member extends Model
{
    use SoftDeletes;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function rentalMembers(): HasMany
    {
        return $this->hasMany(RentalMember::class);
    }

    public function earnings(): HasMany
    {
        return $this->hasMany(MemberEarning::class);
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(MemberPayout::class);
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
