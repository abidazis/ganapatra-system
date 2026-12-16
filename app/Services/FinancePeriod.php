<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

class FinancePeriod
{
    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public string $preset = 'month',
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromRequest(array $data): self
    {
        $preset = (string) ($data['period'] ?? 'month');
        $today = CarbonImmutable::today();

        return match ($preset) {
            'last_month' => new self(
                $today->subMonthNoOverflow()->startOfMonth(),
                $today->subMonthNoOverflow()->endOfMonth(),
                'last_month',
            ),
            'year' => new self($today->startOfYear(), $today->endOfYear(), 'year'),
            'custom' => new self(
                CarbonImmutable::parse((string) ($data['from'] ?? $today->toDateString()))->startOfDay(),
                CarbonImmutable::parse((string) ($data['to'] ?? $today->toDateString()))->startOfDay(),
                'custom',
            ),
            default => new self($today->startOfMonth(), $today->endOfMonth(), 'month'),
        };
    }

    public function label(): string
    {
        return match ($this->preset) {
            'last_month' => 'Bulan lalu',
            'year' => 'Tahun ini',
            'custom' => $this->from->format('d M Y').' – '.$this->to->format('d M Y'),
            default => 'Bulan ini',
        };
    }

    public function fromDate(): string
    {
        return $this->from->toDateString();
    }

    public function toDate(): string
    {
        return $this->to->toDateString();
    }

    public function contains(CarbonInterface $date): bool
    {
        $value = $date->format('Y-m-d');

        return $value >= $this->fromDate() && $value <= $this->toDate();
    }

    /**
     * @return array{from: string, to: string, period: string}
     */
    public function toQuery(): array
    {
        return [
            'from' => $this->fromDate(),
            'to' => $this->toDate(),
            'period' => $this->preset,
        ];
    }

    public static function assertValidRange(string $from, string $to): void
    {
        if (CarbonImmutable::parse($from)->gt(CarbonImmutable::parse($to))) {
            throw ValidationException::withMessages([
                'to' => 'Tanggal akhir periode tidak boleh sebelum tanggal awal.',
            ]);
        }
    }
}
