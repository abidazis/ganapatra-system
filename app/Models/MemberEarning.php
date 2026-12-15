<?php

namespace App\Models;

use App\Enums\EarningStatus;
use App\Enums\MemberRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'rental_share_id',
    'rental_id',
    'member_id',
    'role',
    'amount',
    'status',
    'payout_id',
])]
class MemberEarning extends Model
{
    public function rentalShare(): BelongsTo
    {
        return $this->belongsTo(RentalShare::class);
    }

    public function rental(): BelongsTo
    {
        return $this->belongsTo(Rental::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function payout(): BelongsTo
    {
        return $this->belongsTo(MemberPayout::class);
    }

    protected function casts(): array
    {
        return [
            'role' => MemberRole::class,
            'amount' => 'integer',
            'status' => EarningStatus::class,
        ];
    }
}
