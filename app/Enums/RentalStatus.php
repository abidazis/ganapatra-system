<?php

namespace App\Enums;

enum RentalStatus: string
{
    case Draft = 'draft';
    case Booked = 'booked';
    case PickedUp = 'picked_up';
    case Returned = 'returned';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Booked => 'Dipesan',
            self::PickedUp => 'Dikirim/Diserahkan',
            self::Returned => 'Dikembalikan',
            self::Completed => 'Selesai',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function locksStock(): bool
    {
        return in_array($this, [self::Booked, self::PickedUp], true);
    }
}
