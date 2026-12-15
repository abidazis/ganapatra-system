<?php

if (! function_exists('rupiah')) {
    function rupiah(int|float|string|null $amount, bool $withPrefix = true): string
    {
        $value = (int) round((float) $amount);
        $formatted = number_format(abs($value), 0, ',', '.');
        $sign = $value < 0 ? '-' : '';

        return $sign.($withPrefix ? 'Rp ' : '').$formatted;
    }
}
