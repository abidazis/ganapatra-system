<?php

namespace App\Enums;

enum AvailabilityStatus: string
{
    case Available = 'available';
    case Limited = 'limited';
    case Full = 'full';

    public function label(): string
    {
        return match ($this) {
            self::Available => 'Tersedia',
            self::Limited => 'Terbatas',
            self::Full => 'Penuh',
        };
    }
}
