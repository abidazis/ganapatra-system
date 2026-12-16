<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\RentalStatus;
use App\Enums\TransactionType;
use App\Models\CashAccount;
use App\Models\Invoice;
use App\Models\Rental;
use App\Models\RentalRefund;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RentalCancellationService
{
    public function __construct(
        private FinanceService $finance,
        private InvoiceService $invoices,
        private DepositService $deposits,
        private ActivityLogger $logger,
        private PrivateFileService $files,
        private AvailabilityService $availability,
    ) {}

    /**
     * Batalkan sewa draft/booked. Bila ada pembayaran aktif, refund_amount menentukan
     * jumlah yang dikembalikan (0..total dibayar aktif); sisanya menjadi DP hangus.
     *
     * @param  array<string, mixed>  $data
     */
    public function cancel(Rental $rental, array $data): Rental
    {
        $reason = trim((string) ($data['cancel_reason'] ?? ''));

        if ($reason === '') {
            throw ValidationException::withMessages([
                'cancel_reason' => 'Alasan pembatalan wajib diisi.',
            ]);
        }

        $user = Auth::user();

        return DB::transaction(function () use ($rental, $data, $reason, $user): Rental {
            $lockedRental = Rental::query()->whereKey($rental->id)->lockForUpdate()->firstOrFail();

            if (! in_array($lockedRental->status, [RentalStatus::Draft, RentalStatus::Booked], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Sewa yang sudah dikirim/diserahkan atau selesai tidak dapat dibatalkan.',
                ]);
            }

            $invoice = Invoice::query()
                ->where('rental_id', $lockedRental->id)
                ->lockForUpdate()
                ->first();

            $activePaid = $invoice
                ? $this->invoices->activePaidTotal($lockedRental)
                : 0;

            if ($activePaid > 0) {
                if (! $user || ! $user->can('rental.manage') || ! $user->can('payment.manage')) {
                    throw new AuthorizationException('Pembatalan sewa dengan pembayaran aktif membutuhkan hak akses rental.manage dan payment.manage.');
                }
            }

            if ($this->deposits->heldBalance($lockedRental) > 0) {
                throw ValidationException::withMessages([
                    'status' => 'Sewa masih memiliki saldo deposit yang ditahan. Kembalikan deposit terlebih dahulu.',
                ]);
            }

            $refundAmount = (int) ($data['refund_amount'] ?? 0);
            $forfeitedAmount = 0;

            if ($refundAmount < 0 || ($activePaid > 0 && $refundAmount > $activePaid) || ($activePaid <= 0 && $refundAmount > 0)) {
                throw ValidationException::withMessages([
                    'refund_amount' => 'Nominal pengembalian dana harus antara Rp 0 dan total pembayaran aktif ('.rupiah($activePaid).').',
                ]);
            }

            if ($activePaid > 0) {
                $forfeitedAmount = $activePaid - $refundAmount;
            }

            $refund = null;
            $proofPath = null;

            if ($refundAmount > 0) {
                $account = CashAccount::query()->find((int) ($data['cash_account_id'] ?? 0));

                if (! $account || ! $account->is_active) {
                    throw ValidationException::withMessages([
                        'cash_account_id' => 'Akun kas tidak ditemukan atau tidak aktif.',
                    ]);
                }

                $method = PaymentMethod::tryFrom((string) ($data['method'] ?? ''));

                if (! $method || $method === PaymentMethod::Deposit) {
                    throw ValidationException::withMessages([
                        'method' => 'Metode pengembalian dana tidak valid.',
                    ]);
                }

                try {
                    $refundedAt = CarbonImmutable::parse((string) ($data['refunded_at'] ?? 'now'));
                } catch (\Throwable) {
                    throw ValidationException::withMessages([
                        'refunded_at' => 'Tanggal pengembalian dana tidak valid.',
                    ]);
                }

                if ($refundedAt->gt(CarbonImmutable::now())) {
                    throw ValidationException::withMessages([
                        'refunded_at' => 'Tanggal pengembalian dana tidak boleh di masa depan.',
                    ]);
                }

                $this->finance->assertPeriodOpen($refundedAt, 'refunded_at');

                $this->finance->lockAccountsAndAssertBalances([(int) $account->id => -1 * $refundAmount], 'refund_amount');

                $proof = $data['proof'] ?? null;

                if ($proof instanceof UploadedFile) {
                    $proofPath = $this->files->store($proof, 'rental_refunds/proofs', 'proof');
                }

                $refund = RentalRefund::query()->create([
                    'rental_id' => $lockedRental->id,
                    'invoice_id' => $invoice?->id,
                    'amount' => $refundAmount,
                    'method' => $method->value,
                    'cash_account_id' => $account->id,
                    'refunded_at' => $refundedAt,
                    'proof_path' => $proofPath,
                    'note' => $this->nullableNote($data['note'] ?? null),
                    'created_by' => $user?->id,
                ]);

                $attachment = $proofPath
                    ? $this->finance->attachmentData(
                        $proofPath,
                        'bukti-refund-'.$refund->id.'.'.pathinfo($proofPath, PATHINFO_EXTENSION),
                    )
                    : null;

                $transaction = $this->finance->createSystemTransaction(
                    prefix: 'TRX',
                    date: $refundedAt,
                    type: TransactionType::Expense,
                    categoryName: FinanceService::CATEGORY_REFUND,
                    categoryType: 'expense',
                    cashAccountId: (int) $account->id,
                    amount: $refundAmount,
                    description: 'Pengembalian pembayaran sewa '.$lockedRental->code.' - '.($lockedRental->customer?->name ?? 'Pelanggan'),
                    reference: $refund,
                    createdBy: $user?->id,
                    attachment: $attachment,
                );

                $refund->update(['transaction_id' => $transaction->id]);

                $this->logger->log('rental.refund_created', $refund, null, [
                    'rental_id' => $lockedRental->id,
                    'amount' => $refundAmount,
                    'method' => $method->value,
                    'cash_account_id' => $account->id,
                    'transaction_id' => $transaction->id,
                    'refunded_at' => $refundedAt->toDateTimeString(),
                ], $user?->id);
            }

            $this->invoices->voidFor($lockedRental, $reason, $activePaid > 0);

            $oldStatus = $lockedRental->status;
            $lockedRental->update([
                'status' => RentalStatus::Cancelled->value,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
                'refunded_amount' => $refundAmount,
                'forfeited_amount' => $forfeitedAmount,
            ]);

            $this->logger->log('rental.cancelled', $lockedRental, [
                'status' => $oldStatus->value,
            ], [
                'status' => RentalStatus::Cancelled->value,
                'cancel_reason' => $reason,
                'cancelled_at' => $lockedRental->cancelled_at?->toDateTimeString(),
                'paid_total' => $activePaid,
                'refunded_amount' => $refundAmount,
                'forfeited_amount' => $forfeitedAmount,
                'rental_refund_id' => $refund?->id,
            ], $user?->id);

            $productIds = $lockedRental->items()
                ->join('product_variants', 'product_variants.id', '=', 'rental_items.product_variant_id')
                ->pluck('product_variants.product_id')
                ->map(fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

            $this->availability->forgetProducts($productIds);

            return $lockedRental->refresh();
        });
    }

    private function nullableNote(mixed $note): ?string
    {
        $trimmed = trim((string) ($note ?? ''));

        return $trimmed !== '' ? $trimmed : null;
    }
}
