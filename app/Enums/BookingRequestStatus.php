<?php

namespace App\Enums;

enum BookingRequestStatus: string
{
    case Baru = 'new';
    case Contacted = 'contacted';
    case Converted = 'converted';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Baru => 'Baru',
            self::Contacted => 'Dihubungi',
            self::Converted => 'Dikonversi',
            self::Rejected => 'Ditolak',
        };
    }
}
