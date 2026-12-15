<?php

namespace App\Enums;

enum RentalSource: string
{
    case Manual = 'manual';
    case Landing = 'landing';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'Manual',
            self::Landing => 'Landing Page',
        };
    }
}
