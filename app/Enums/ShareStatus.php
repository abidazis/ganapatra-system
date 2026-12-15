<?php

namespace App\Enums;

enum ShareStatus: string
{
    case Estimated = 'estimated';
    case Confirmed = 'confirmed';
    case Void = 'void';

    public function label(): string
    {
        return match ($this) {
            self::Estimated => 'Estimasi',
            self::Confirmed => 'Dikonfirmasi',
            self::Void => 'Batal',
        };
    }
}
