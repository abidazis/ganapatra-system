<?php

namespace App\Enums;

enum DepositMovementType: string
{
    case Received = 'received';
    case Refunded = 'refunded';
    case Applied = 'applied';

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Deposit Diterima',
            self::Refunded => 'Deposit Dikembalikan',
            self::Applied => 'Deposit Dipakai',
        };
    }
}
