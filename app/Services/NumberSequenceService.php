<?php

namespace App\Services;

use App\Models\NumberSequence;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class NumberSequenceService
{
    /**
     * Ambil nomor urut berikutnya untuk prefix pada bulan berjalan, aman untuk request paralel.
     * Format: PREFIX/YYYY/MM/0001, reset setiap bulan.
     */
    public function next(string $prefix, ?CarbonInterface $date = null): string
    {
        $prefix = strtoupper($prefix);
        $date = $date ? CarbonImmutable::parse($date->format('Y-m-d')) : CarbonImmutable::today();
        $key = $prefix.'-'.$date->format('Y-m');

        return DB::transaction(function () use ($prefix, $date, $key): string {
            $now = now();

            DB::table('number_sequences')->insertOrIgnore([
                'key' => $key,
                'last_number' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $sequence = NumberSequence::query()
                ->where('key', $key)
                ->lockForUpdate()
                ->firstOrFail();

            $nextNumber = (int) $sequence->last_number + 1;
            $sequence->update(['last_number' => $nextNumber]);

            return sprintf(
                '%s/%s/%s/%04d',
                $prefix,
                $date->format('Y'),
                $date->format('m'),
                $nextNumber,
            );
        });
    }

    public function nextRental(?CarbonInterface $date = null): string
    {
        return $this->next('SWA', $date);
    }
}
