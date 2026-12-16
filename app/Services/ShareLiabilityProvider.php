<?php

namespace App\Services;

/**
 * Sumber angka kewajiban V (bagi hasil pengurus) untuk dashboard keuangan.
 * Fase 5 belum menghitung V sehingga mengembalikan 0; implementasi penuh di Fase 6.
 */
class ShareLiabilityProvider
{
    public function unpaidLiability(): int
    {
        return 0;
    }
}
