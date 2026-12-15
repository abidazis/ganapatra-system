<?php

namespace App\Enums;

enum EarningStatus: string
{
    case Estimated = 'estimated';
    case Confirmed = 'confirmed';
    case Paid = 'paid';
    case Void = 'void';

    public function label(): string
    {
        return match ($this) {
            self::Estimated => 'Estimasi',
            self::Confirmed => 'Siap Cair',
            self::Paid => 'Sudah Dibayar',
            self::Void => 'Batal',
        };
    }
}
