<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Models\ProductVariant;
use App\Services\RentalService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

#[Signature('ganapatra:stress-book-rentals {variant_id : ID varian yang diuji} {qty=1 : Qty per percobaan} {--iterations=10 : Jumlah percobaan} {--event-start= : Tanggal acara mulai (Y-m-d)} {--event-end= : Tanggal acara selesai (Y-m-d)}')]
#[Description('Uji beban kecil: membuat lalu memesan sewa berulang untuk menguji kunci stok anti-oversell. Jalankan di dua terminal dengan variant_id dan tanggal acara yang sama.')]
class StressBookRentals extends Command
{
    public function handle(RentalService $rentals): int
    {
        if (app()->environment('production')) {
            $this->error('Perintah uji beban tidak boleh dijalankan di lingkungan production.');

            return self::FAILURE;
        }

        $variant = ProductVariant::query()->with('product')->find((int) $this->argument('variant_id'));

        if (! $variant) {
            $this->error('Varian tidak ditemukan.');

            return self::FAILURE;
        }

        $qty = max(1, (int) $this->argument('qty'));
        $iterations = max(1, (int) $this->option('iterations'));
        $eventStart = (string) ($this->option('event-start') ?: CarbonImmutable::today()->addDays(3)->toDateString());
        $eventEnd = (string) ($this->option('event-end') ?: $eventStart);
        $defaults = $rentals->defaultDatesForEvent(
            CarbonImmutable::parse($eventStart),
            CarbonImmutable::parse($eventEnd),
        );

        $customer = Customer::query()->firstOrCreate(
            ['phone' => '080000000000'],
            ['name' => 'Pelanggan Uji Beban', 'notes' => 'Dibuat oleh perintah stress-book-rentals.'],
        );

        $this->info("Varian {$variant->sku} (stok {$variant->stock_total}), qty {$qty}, {$iterations} iterasi, acara {$eventStart} s/d {$eventEnd}.");

        $success = 0;
        $rejected = 0;

        for ($iteration = 1; $iteration <= $iterations; $iteration++) {
            $rental = null;

            try {
                $rental = $rentals->create([
                    'customer_id' => $customer->id,
                    'event_start_date' => $eventStart,
                    'event_end_date' => $eventEnd,
                    'start_date' => $defaults['start_date'],
                    'end_date' => $defaults['end_date'],
                    'items' => [
                        [
                            'product_variant_id' => $variant->id,
                            'qty' => $qty,
                            'price_per_day' => (int) ($variant->product?->price_per_day ?? 0),
                        ],
                    ],
                    'discount' => 0,
                    'notes' => 'Uji beban #'.$iteration,
                ]);

                $rentals->book($rental);
                $success++;
                $this->line("OK       #{$iteration} {$rental->code}");
            } catch (ValidationException $exception) {
                $rejected++;
                $message = collect($exception->errors())->flatten()->first() ?? $exception->getMessage();
                $this->warn("DITOLAK  #{$iteration} {$message}");

                if ($rental) {
                    try {
                        $rentals->deleteDraft($rental);
                    } catch (\Throwable) {
                        // Abaikan kegagalan pembersihan draft saat pengujian beban.
                    }
                }
            }
        }

        $this->newLine();
        $this->info("Selesai: {$success} berhasil dipesan, {$rejected} ditolak.");

        return self::SUCCESS;
    }
}
