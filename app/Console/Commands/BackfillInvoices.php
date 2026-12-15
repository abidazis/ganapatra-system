<?php

namespace App\Console\Commands;

use App\Enums\RentalStatus;
use App\Models\Rental;
use App\Services\InvoiceService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('invoices:backfill {--dry-run : Tampilkan sewa yang akan dibuatkan invoice tanpa menyimpan}')]
#[Description('Terbitkan invoice untuk sewa berstatus booked ke atas yang belum memiliki invoice. Tanggal terbit mengikuti tanggal sewa dibuat.')]
class BackfillInvoices extends Command
{
    public function handle(InvoiceService $invoices): int
    {
        $statuses = [
            RentalStatus::Booked->value,
            RentalStatus::PickedUp->value,
            RentalStatus::Returned->value,
            RentalStatus::Completed->value,
        ];

        $rentals = Rental::query()
            ->whereIn('status', $statuses)
            ->whereDoesntHave('invoice')
            ->orderBy('id')
            ->get();

        if ($rentals->isEmpty()) {
            $this->info('Tidak ada sewa yang memerlukan invoice.');

            return self::SUCCESS;
        }

        $created = 0;

        foreach ($rentals as $rental) {
            if ($this->option('dry-run')) {
                $this->line("DRY-RUN {$rental->code} (status {$rental->status->value}, total ".rupiah($rental->grand_total).')');
                $created++;

                continue;
            }

            $invoice = $invoices->issueFor($rental, $rental->created_at);

            if ($invoice->rental_id === $rental->id) {
                $this->line("{$rental->code} → {$invoice->number}");
                $created++;
            }
        }

        $this->info(($this->option('dry-run') ? 'Kandidat' : 'Invoice dibuat').": {$created}.");

        return self::SUCCESS;
    }
}
