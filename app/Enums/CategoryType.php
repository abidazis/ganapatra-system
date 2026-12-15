<?php

namespace App\Enums;

enum CategoryType: string
{
    case Kostum = 'kostum';
    case Seragam = 'seragam';
    case AtributPaskibra = 'atribut_paskibra';

    public function label(): string
    {
        return match ($this) {
            self::Kostum => 'Kostum',
            self::Seragam => 'Seragam',
            self::AtributPaskibra => 'Atribut Paskibra',
        };
    }
}
