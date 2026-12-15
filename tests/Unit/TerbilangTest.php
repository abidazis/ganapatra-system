<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class TerbilangTest extends TestCase
{
    public function test_nominal_contoh_dan_batas(): void
    {
        $cases = [
            0 => 'Nol Rupiah',
            1 => 'Satu Rupiah',
            11 => 'Sebelas Rupiah',
            100 => 'Seratus Rupiah',
            1000 => 'Seribu Rupiah',
            100000 => 'Seratus Ribu Rupiah',
            1000000 => 'Satu Juta Rupiah',
            1250000 => 'Satu Juta Dua Ratus Lima Puluh Ribu Rupiah',
            2001000 => 'Dua Juta Seribu Rupiah',
            11000000 => 'Sebelas Juta Rupiah',
            101000000 => 'Seratus Satu Juta Rupiah',
            2000000000 => 'Dua Miliar Rupiah',
            1000000000000 => 'Satu Triliun Rupiah',
            1250250000 => 'Satu Miliar Dua Ratus Lima Puluh Juta Dua Ratus Lima Puluh Ribu Rupiah',
        ];

        foreach ($cases as $amount => $expected) {
            $this->assertSame($expected, terbilang($amount), "Nominal {$amount}");
        }
    }

    public function test_string_dan_float_dibulatkan_serta_negatif(): void
    {
        $this->assertSame('Seribu Rupiah', terbilang('1000'));
        $this->assertSame('Dua Juta Rupiah', terbilang(2000000.0));
        $this->assertSame('Minus Seribu Rupiah', terbilang(-1000));
        $this->assertSame('Nol Rupiah', terbilang(null));
    }
}
