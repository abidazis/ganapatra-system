<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Rental;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InvoiceService
{
    public function __construct(
        private NumberSequenceService $sequence,
        private ActivityLogger $logger,
    ) {}

    public function dueDays(): int
    {
        return max(0, (int) Setting::get('invoice.due_days', 3));
    }

    /**
     * Terbitkan invoice untuk sewa (satu invoice per sewa). Idempoten.
     */
    public function issueFor(Rental $rental, ?CarbonInterface $issueDate = null): Invoice
    {
        return DB::transaction(function () use ($rental, $issueDate): Invoice {
            $lockedRental = Rental::query()->whereKey($rental->id)->lockForUpdate()->firstOrFail();

            $existing = Invoice::query()->where('rental_id', $lockedRental->id)->first();

            if ($existing) {
                return $existing;
            }

            $issue = $issueDate
                ? CarbonImmutable::parse($issueDate->format('Y-m-d'))
                : CarbonImmutable::today();

            $invoice = Invoice::query()->create([
                'number' => $this->sequence->next('INV', $issue),
                'rental_id' => $lockedRental->id,
                'issue_date' => $issue->toDateString(),
                'due_date' => $issue->addDays($this->dueDays())->toDateString(),
                'total' => (int) $lockedRental->grand_total,
                'paid' => 0,
                'status' => $this->statusFor((int) $lockedRental->grand_total, 0)->value,
            ]);

            $this->logger->log('invoice.issued', $invoice, null, [
                'number' => $invoice->number,
                'rental_id' => $lockedRental->id,
                'total' => $invoice->total,
                'due_date' => $invoice->due_date?->toDateString(),
            ]);

            return $invoice->refresh();
        });
    }

    /**
     * Sinkronkan total, pembayaran non-void, status invoice, dan rentals.paid_total.
     */
    public function sync(Rental $rental): ?Invoice
    {
        return DB::transaction(function () use ($rental): ?Invoice {
            $invoice = Invoice::query()
                ->where('rental_id', $rental->id)
                ->lockForUpdate()
                ->first();

            if (! $invoice) {
                return null;
            }

            if ($invoice->status === InvoiceStatus::Void) {
                return $invoice;
            }

            $paid = (int) Payment::query()
                ->where('invoice_id', $invoice->id)
                ->notVoided()
                ->sum('amount');

            $total = (int) $rental->grand_total;
            $status = $this->statusFor($total, $paid);

            $invoice->update([
                'total' => $total,
                'paid' => $paid,
                'status' => $status->value,
            ]);

            $rental->forceFill(['paid_total' => $paid])->save();

            return $invoice->refresh();
        });
    }

    public function statusFor(int $total, int $paid): InvoiceStatus
    {
        if ($paid >= $total) {
            return InvoiceStatus::Paid;
        }

        if ($paid <= 0) {
            return InvoiceStatus::Unpaid;
        }

        return InvoiceStatus::Partial;
    }

    /**
     * Jumlah pembayaran aktif (tidak void) untuk sewa.
     */
    public function activePaidTotal(Rental $rental): int
    {
        $invoiceId = Invoice::query()->where('rental_id', $rental->id)->value('id');

        if (! $invoiceId) {
            return 0;
        }

        return (int) Payment::query()
            ->where('invoice_id', $invoiceId)
            ->notVoided()
            ->sum('amount');
    }

    /**
     * Void invoice sewa. Ditolak bila masih ada pembayaran aktif, kecuali
     * pembatalan sewa berpembayaran sudah diselesaikan lewat refund/DP hangus.
     */
    public function voidFor(Rental $rental, ?string $reason = null, bool $allowActivePayments = false): ?Invoice
    {
        return DB::transaction(function () use ($rental, $reason, $allowActivePayments): ?Invoice {
            $invoice = Invoice::query()
                ->where('rental_id', $rental->id)
                ->lockForUpdate()
                ->first();

            if (! $invoice || $invoice->status === InvoiceStatus::Void) {
                return $invoice;
            }

            $activePayments = (int) Payment::query()
                ->where('invoice_id', $invoice->id)
                ->notVoided()
                ->sum('amount');

            if ($activePayments > 0 && ! $allowActivePayments) {
                throw ValidationException::withMessages([
                    'invoice' => 'Sewa memiliki pembayaran aktif. Void pembayaran terlebih dahulu sebelum membatalkan sewa.',
                ]);
            }

            $oldStatus = $invoice->status;
            $invoice->update(['status' => InvoiceStatus::Void->value]);

            $this->logger->log('invoice.voided', $invoice, [
                'status' => $oldStatus->value,
            ], [
                'status' => InvoiceStatus::Void->value,
                'reason' => $reason,
            ]);

            return $invoice->refresh();
        });
    }
}
