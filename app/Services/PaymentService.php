<?php

namespace App\Services;

use App\Enums\DepositMovementType;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Models\CashAccount;
use App\Models\DepositMovement;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Transaction;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    public function __construct(
        private InvoiceService $invoices,
        private FinanceService $finance,
        private NumberSequenceService $sequence,
        private ActivityLogger $logger,
        private PrivateFileService $files,
    ) {}

    public function storeProof(UploadedFile $file): string
    {
        return $this->files->store($file, 'payments/proofs');
    }

    /**
     * Catat pembayaran pada invoice (mendukung cicilan). Aman dari klik ganda lewat client_token.
     *
     * @param  array<string, mixed>  $data
     */
    public function record(Invoice $invoice, array $data): Payment
    {
        $clientToken = isset($data['client_token']) && trim((string) $data['client_token']) !== ''
            ? trim((string) $data['client_token'])
            : null;

        if ($clientToken !== null) {
            $existing = Payment::query()->where('client_token', $clientToken)->first();

            if ($existing) {
                return $existing;
            }
        }

        return DB::transaction(function () use ($invoice, $data, $clientToken): Payment {
            $lockedInvoice = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($clientToken !== null) {
                $existing = Payment::query()->where('client_token', $clientToken)->first();

                if ($existing) {
                    return $existing;
                }
            }

            if ($lockedInvoice->status === InvoiceStatus::Void) {
                throw ValidationException::withMessages([
                    'invoice' => 'Invoice sudah dibatalkan dan tidak dapat menerima pembayaran.',
                ]);
            }

            $paid = (int) Payment::query()
                ->where('invoice_id', $lockedInvoice->id)
                ->notVoided()
                ->sum('amount');
            $remaining = (int) $lockedInvoice->total - $paid;
            $amount = (int) ($data['amount'] ?? 0);

            if ($remaining <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'Invoice sudah lunas dan tidak dapat menerima pembayaran.',
                ]);
            }

            if ($amount < 1) {
                throw ValidationException::withMessages([
                    'amount' => 'Nominal pembayaran minimal Rp 1.',
                ]);
            }

            if ($amount > $remaining) {
                throw ValidationException::withMessages([
                    'amount' => 'Nominal pembayaran melebihi sisa tagihan ('.rupiah(max(0, $remaining)).').',
                ]);
            }

            $paidAt = CarbonImmutable::parse((string) ($data['paid_at'] ?? ''));

            if ($paidAt->gt(CarbonImmutable::now())) {
                throw ValidationException::withMessages([
                    'paid_at' => 'Tanggal pembayaran tidak boleh di masa depan.',
                ]);
            }

            $this->finance->assertPeriodOpen($paidAt, 'paid_at');

            $account = CashAccount::query()->find((int) ($data['cash_account_id'] ?? 0));

            if (! $account || ! $account->is_active) {
                throw ValidationException::withMessages([
                    'cash_account_id' => 'Akun kas tidak ditemukan atau tidak aktif.',
                ]);
            }

            $method = PaymentMethod::tryFrom((string) ($data['method'] ?? ''));

            if (! $method) {
                throw ValidationException::withMessages([
                    'method' => 'Metode pembayaran tidak valid.',
                ]);
            }

            $userId = isset($data['created_by']) ? (int) $data['created_by'] : Auth::id();

            $payment = Payment::query()->create([
                'invoice_id' => $lockedInvoice->id,
                'client_token' => $clientToken,
                'amount' => $amount,
                'method' => $method->value,
                'paid_at' => $paidAt,
                'proof_path' => $data['proof_path'] ?? null,
                'cash_account_id' => $account->id,
                'note' => isset($data['note']) && trim((string) $data['note']) !== ''
                    ? trim((string) $data['note'])
                    : null,
                'created_by' => $userId,
            ]);

            $issuedAt = CarbonImmutable::now();

            Receipt::query()->create([
                'number' => $this->sequence->next('KWT', $issuedAt),
                'payment_id' => $payment->id,
                'issued_at' => $issuedAt,
            ]);

            $this->finance->recordPaymentIncome($payment);

            $rental = $lockedInvoice->rental()->firstOrFail();
            $this->invoices->sync($rental);

            $this->logger->log('payment.created', $payment, null, [
                'invoice_number' => $lockedInvoice->number,
                'rental_id' => $lockedInvoice->rental_id,
                'amount' => $payment->amount,
                'method' => $payment->method->value,
                'paid_at' => $payment->paid_at?->toDateTimeString(),
                'cash_account_id' => $payment->cash_account_id,
            ]);

            return $payment->refresh()->load(['receipt', 'transaction', 'invoice']);
        });
    }

    /**
     * Void pembayaran (tanpa hapus fisik). Pembayaran deposit ikut membatalkan
     * pemakaian deposit dan transaksi pengeluaran non-laba terkait dalam satu transaksi DB.
     */
    public function void(Payment $payment, string $reason): Payment
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages([
                'void_reason' => 'Alasan pembatalan pembayaran wajib diisi.',
            ]);
        }

        return DB::transaction(function () use ($payment, $reason): Payment {
            $lockedPayment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $invoice = Invoice::query()->whereKey($lockedPayment->invoice_id)->lockForUpdate()->firstOrFail();

            if ($lockedPayment->isVoided()) {
                throw ValidationException::withMessages([
                    'payment' => 'Pembayaran ini sudah dibatalkan sebelumnya.',
                ]);
            }

            $this->finance->assertPeriodOpen($lockedPayment->paid_at, 'payment');

            $userId = Auth::id();

            if ($lockedPayment->method === PaymentMethod::Deposit) {
                $movement = DepositMovement::query()
                    ->where('payment_id', $lockedPayment->id)
                    ->where('type', DepositMovementType::Applied->value)
                    ->whereNull('voided_at')
                    ->lockForUpdate()
                    ->first();

                if (! $movement) {
                    throw ValidationException::withMessages([
                        'payment' => 'Data pemakaian deposit untuk pembayaran ini tidak ditemukan; pembayaran deposit tidak dapat di-void sendirian.',
                    ]);
                }

                if ($movement->transaction_id) {
                    $expense = Transaction::query()->find($movement->transaction_id);

                    if ($expense) {
                        $this->finance->voidTransaction($expense, $reason, $userId);
                    }
                }

                $movement->update([
                    'voided_at' => now(),
                    'voided_by' => $userId,
                    'void_reason' => $reason,
                ]);
            }

            $lockedPayment->update([
                'voided_at' => now(),
                'voided_by' => $userId,
                'void_reason' => $reason,
            ]);

            if ($receipt = $lockedPayment->receipt) {
                $receipt->update([
                    'voided_at' => now(),
                    'voided_by' => $userId,
                    'void_reason' => $reason,
                ]);
            }

            $income = Transaction::query()
                ->where('reference_type', Payment::class)
                ->where('reference_id', $lockedPayment->id)
                ->notVoided()
                ->first();

            if ($income) {
                $this->finance->voidTransaction($income, $reason, $userId);
            }

            $this->invoices->sync($invoice->rental()->firstOrFail());

            $this->logger->log('payment.voided', $lockedPayment, [
                'voided_at' => null,
            ], [
                'voided_at' => $lockedPayment->voided_at?->toDateTimeString(),
                'void_reason' => $reason,
                'invoice_number' => $invoice->number,
                'amount' => $lockedPayment->amount,
                'method' => $lockedPayment->method->value,
            ]);

            return $lockedPayment->refresh()->load(['receipt', 'transaction', 'invoice']);
        });
    }
}
