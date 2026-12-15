<?php

if (! function_exists('terbilang')) {
    /**
     * Ubah nominal Rupiah menjadi kalimat terbilang Bahasa Indonesia.
     * Contoh: 1.250.000 -> "Satu Juta Dua Ratus Lima Puluh Ribu Rupiah".
     */
    function terbilang(int|float|string|null $amount): string
    {
        $value = (int) round((float) $amount);
        $prefix = '';

        if ($value < 0) {
            $prefix = 'Minus ';
            $value = abs($value);
        }

        if ($value === 0) {
            return $prefix.'Nol Rupiah';
        }

        $words = array_map('ucfirst', explode(' ', trim(terbilang_words($value))));

        return $prefix.implode(' ', $words).' Rupiah';
    }
}

if (! function_exists('terbilang_words')) {
    /**
     * @internal
     */
    function terbilang_words(int $value): string
    {
        $units = [
            0 => 'nol',
            1 => 'satu',
            2 => 'dua',
            3 => 'tiga',
            4 => 'empat',
            5 => 'lima',
            6 => 'enam',
            7 => 'tujuh',
            8 => 'delapan',
            9 => 'sembilan',
            10 => 'sepuluh',
            11 => 'sebelas',
        ];

        if ($value < 12) {
            return $units[$value];
        }

        if ($value < 20) {
            return terbilang_words($value - 10).' belas';
        }

        if ($value < 100) {
            $tens = intdiv($value, 10);
            $rest = $value % 10;

            return trim($units[$tens].' puluh '.($rest > 0 ? terbilang_words($rest) : ''));
        }

        if ($value < 200) {
            return 'seratus'.($value > 100 ? ' '.terbilang_words($value - 100) : '');
        }

        if ($value < 1000) {
            $hundreds = intdiv($value, 100);
            $rest = $value % 100;

            return trim($units[$hundreds].' ratus '.($rest > 0 ? terbilang_words($rest) : ''));
        }

        if ($value < 2000) {
            return 'seribu'.($value > 1000 ? ' '.terbilang_words($value - 1000) : '');
        }

        $scales = [
            1_000_000_000_000 => 'triliun',
            1_000_000_000 => 'miliar',
            1_000_000 => 'juta',
            1_000 => 'ribu',
        ];

        foreach ($scales as $scale => $name) {
            if ($value >= $scale) {
                $chunk = intdiv($value, $scale);
                $rest = $value % $scale;

                return trim(terbilang_words($chunk).' '.$name.' '.($rest > 0 ? terbilang_words($rest) : ''));
            }
        }

        return '';
    }
}
