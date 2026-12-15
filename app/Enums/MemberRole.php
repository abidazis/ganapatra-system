<?php

namespace App\Enums;

enum MemberRole: string
{
    case Referrer = 'referrer';
    case Preparer = 'preparer';

    public function label(): string
    {
        return match ($this) {
            self::Referrer => 'Referrer',
            self::Preparer => 'Penyiap',
        };
    }
}
