<?php

namespace App\Services;

use App\Enums\DepositMovementType;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\RentalStatus;
use App\Enums\TransactionType;
use App\Models\CashAccount;
use App\Models\DepositMovement;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Rental;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DepositService
{
    public function __construct(
        private PaymentService $payments,
        private FinanceService $finance,
        private ActivityLogger $logger,
        private PrivateFileService $files,
        private InvoiceService $invoices,
    ) {}

    public function storeProof(UploadedFile $file): string
    {
        return $this->files->store($file, 'deposits/proofs');
    }

    /**
     * Saldo deposit yang masih ditahan = received − refunded − applied (non-void).
     */
    public function heldBalance(Rental|int $rental): int
    {
        $rentalId = $rental instanceof Rental ? (int) $rental->id : $rental;

        $received = (int) DepositMovement::query()
            ->where('rental_id', $rentalId)
            ->where('type', DepositMovementType::Received->value)
            ->whereNull('voided_at')
            ->sum('amount');

        $out = (int) DepositMovement::query()
            ->where('rental_id', $rentalId)
            ->whereIn('type', [DepositMovementType::Refunded->value, DepositMovementType::Applied->value])
            ->whereNull('voided_at')
            ->sum('amount');

        return $received - $out;
    }

    public function receivedTotal(Rental|int $rental): int
    {
        $rentalId = $rental instanceof Rental ? (int) $rental->id : $rental;

        return (int) DepositMovement::query()
            ->where('rental_id', $rentalId)
            ->where('type', DepositMovementType::Received->value)
            ->whereNull('voided_at')
            ->sum('amount');
    }

    /**
     * Terima deposit dari pelanggan (pemasukan titipan, bukan laba).
     *
     * @param  array<string, mixed>  $data
     */
    public function receive(Rental $rental, array $data): DepositMovement
    {
        return DB::transaction(function () use ($rental, $data): DepositMovement {
            $lockedRental = Rental::query()->whereKey($rental->id)->lockForUpdate()->firstOrFail();

            if (! in_array($lockedRental->status, [RentalStatus::Booked, RentalStatus::PickedUp, RentalStatus::Returned], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Deposit hanya dapat diterima untuk sewa berstatus dipesan, dikirim/diserahkan, atau dikembalikan.',
                ]);
            }

            $deposit = (int) $lockedRental->deposit;

            if ($deposit <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'Sewa ini tidak memiliki deposit.',
                ]);
            }

            $amount = (int) ($data['amount'] ?? 0);

            if ($amount < 1) {
                throw ValidationException::withMessages([
                    'amount' => 'Nominal deposit minimal Rp 1.',
                ]);
            }

            $alreadyReceived = $this->receivedTotal($lockedRental);

            if ($alreadyReceived + $amount > $deposit) {
                throw ValidationException::withMessages([
                    'amount' => 'Total deposit diterima melebihi deposit sewa ('.rupiah($deposit).').',
                ]);
            }

            $movedAt = $this->validateMovedAt($data);
            $this->finance->assertPeriodOpen($movedAt, 'moved_at');
            $account = $this->activeAccount($data);
            $userId = Auth::id();

            $movement = DepositMovement::query()->create([
                'rental_id' => $lockedRental->id,
                'type' => DepositMovementType::Received->value,
                'amount' => $amount,
                'method' => isset($data['method']) && $data['method'] !== '' ? (string) $data['method'] : null,
                'cash_account_id' => $account->id,
                'moved_at' => $movedAt,
                'proof_path' => $data['proof_path'] ?? null,
                'note' => $this->nullableNote($data['note'] ?? null),
                'created_by' => $userId,
            ]);

            $attachment = $movement->proof_path
                ? $this->finance->attachmentData($movement->proof_path, 'bukti-deposit-'.$movement->id.'.'.pathinfo($movement->proof_path, PATHINFO_EXTENSION))
                : null;

            $transaction = $this->finance->createSystemTransaction(
                prefix: 'TRX',
                date: $movedAt,
                type: TransactionType::Income,
                categoryName: FinanceService::CATEGORY_DEPOSIT_IN,
                categoryType: 'income',
                cashAccountId: (int) $account->id,
                amount: $amount,
                description: 'Deposit sewa '.$lockedRental->code.' - '.($lockedRental->customer?->name ?? 'Pelanggan'),
                reference: $movement,
                createdBy: $userId,
                attachment: $attachment,
            );

            $movement->update(['transaction_id' => $transaction->id]);

            $this->logger->log('deposit.received', $movement, null, [
                'rental_id' => $lockedRental->id,
                'amount' => $amount,
                'cash_account_id' => $account->id,
                'transaction_id' => $transaction->id,
            ]);

            return $movement->refresh();
        });
    }

    /**
     * Kembalikan deposit setelah barang kembali (pengeluaran titipan, bukan beban laba).
     *
     * @param  array<string, mixed>  $data
     */
    public function refund(Rental $rental, array $data): DepositMovement
    {
        return DB::transaction(function () use ($rental, $data): DepositMovement {
            $lockedRental = Rental::query()->whereKey($rental->id)->lockForUpdate()->firstOrFail();

            if (! in_array($lockedRental->status, [RentalStatus::Booked, RentalStatus::Returned, RentalStatus::Completed], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Deposit hanya dapat dikembalikan untuk sewa berstatus dipesan, dikembalikan, atau selesai.',
                ]);
            }

            $amount = (int) ($data['amount'] ?? 0);

            if ($amount < 1) {
                throw ValidationException::withMessages([
                    'amount' => 'Nominal pengembalian deposit minimal Rp 1.',
                ]);
            }

            $held = $this->heldBalance($lockedRental);

            if ($amount > $held) {
                throw ValidationException::withMessages([
                    'amount' => 'Nominal melebihi saldo deposit yang ditahan ('.rupiah($held).').',
                ]);
            }

            $movedAt = $this->validateMovedAt($data);
            $this->finance->assertPeriodOpen($movedAt, 'moved_at');
            $account = $this->activeAccount($data);
            $this->finance->lockAccountsAndAssertBalances([(int) $account->id => -1 * $amount], 'amount');
            $userId = Auth::id();

            $movement = DepositMovement::query()->create([
                'rental_id' => $lockedRental->id,
                'type' => DepositMovementType::Refunded->value,
                'amount' => $amount,
                'method' => isset($data['method']) && $data['method'] !== '' ? (string) $data['method'] : null,
                'cash_account_id' => $account->id,
                'moved_at' => $movedAt,
                'proof_path' => $data['proof_path'] ?? null,
                'note' => $this->nullableNote($data['note'] ?? null),
                'created_by' => $userId,
            ]);

            $attachment = $movement->proof_path
                ? $this->finance->attachmentData($movement->proof_path, 'bukti-deposit-'.$movement->id.'.'.pathinfo($movement->proof_path, PATHINFO_EXTENSION))
                : null;

            $transaction = $this->finance->createSystemTransaction(
                prefix: 'TRX',
                date: $movedAt,
                type: TransactionType::Expense,
                categoryName: FinanceService::CATEGORY_DEPOSIT_OUT,
                categoryType: 'expense',
                cashAccountId: (int) $account->id,
                amount: $amount,
                description: 'Pengembalian deposit sewa '.$lockedRental->code.' - '.($lockedRental->customer?->name ?? 'Pelanggan'),
                reference: $movement,
                createdBy: $userId,
                attachment: $attachment,
            );

            $movement->update(['transaction_id' => $transaction->id]);

            $this->logger->log('deposit.refunded', $movement, null, [
                'rental_id' => $lockedRental->id,
                'amount' => $amount,
                'cash_account_id' => $account->id,
                'transaction_id' => $transaction->id,
            ]);

            return $movement->refresh();
        });
    }

    /**
     * Pakai deposit untuk membayar tagihan: payment method deposit + transaksi expense
     * non-laba senilai sama pada akun kas yang sama (saldo kas tidak berubah).
     *
     * @param  array<string, mixed>  $data
     */
    public function apply(Rental $rental, array $data): DepositMovement
    {
        return DB::transaction(function () use ($rental, $data): DepositMovement {
            $lockedRental = Rental::query()->whereKey($rental->id)->lockForUpdate()->firstOrFail();

            if (! in_array($lockedRental->status, [RentalStatus::Returned, RentalStatus::Completed], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Deposit hanya dapat dipakai untuk membayar tagihan setelah barang berstatus dikembalikan atau selesai.',
                ]);
            }

            $invoice = Invoice::query()->where('rental_id', $lockedRental->id)->first();

            if (! $invoice || $invoice->status === InvoiceStatus::Void) {
                throw ValidationException::withMessages([
                    'invoice' => 'Invoice tidak tersedia atau sudah dibatalkan.',
                ]);
            }

            $amount = (int) ($data['amount'] ?? 0);

            if ($amount < 1) {
                throw ValidationException::withMessages([
                    'amount' => 'Nominal pemakaian deposit minimal Rp 1.',
                ]);
            }

            $held = $this->heldBalance($lockedRental);

            if ($amount > $held) {
                throw ValidationException::withMessages([
                    'amount' => 'Nominal melebihi saldo deposit yang ditahan ('.rupiah($held).').',
                ]);
            }

            $activePaid = $this->invoices->activePaidTotal($lockedRental);
            $remaining = (int) $invoice->total - $activePaid;

            if ($amount > $remaining) {
                throw ValidationException::withMessages([
                    'amount' => 'Nominal melebihi sisa tagihan ('.rupiah(max(0, $remaining)).').',
                ]);
            }

            $movedAt = $this->validateMovedAt($data);
            $this->finance->assertPeriodOpen($movedAt, 'moved_at');
            $account = $this->activeAccount($data);
            $userId = Auth::id();
            $note = $this->nullableNote($data['note'] ?? null);

            $payment = $this->payments->record($invoice->refresh(), [
                'amount' => $amount,
                'method' => PaymentMethod::Deposit->value,
                'paid_at' => $movedAt->toDateTimeString(),
                'cash_account_id' => $account->id,
                'note' => $note ?? 'Pemakaian deposit sewa '.$lockedRental->code,
                'created_by' => $userId,
            ]);

            $movement = DepositMovement::query()->create([
                'rental_id' => $lockedRental->id,
                'type' => DepositMovementType::Applied->value,
                'amount' => $amount,
                'method' => PaymentMethod::Deposit->value,
                'cash_account_id' => $account->id,
                'moved_at' => $movedAt,
                'note' => $note,
                'payment_id' => $payment->id,
                'created_by' => $userId,
            ]);

            $transaction = $this->finance->createSystemTransaction(
                prefix: 'TRX',
                date: $movedAt,
                type: TransactionType::Expense,
                categoryName: FinanceService::CATEGORY_DEPOSIT_OUT,
                categoryType: 'expense',
                cashAccountId: (int) $account->id,
                amount: $amount,
                description: 'Pemakaian deposit sewa '.$lockedRental->code.' untuk pembayaran tagihan - '.($lockedRental->customer?->name ?? 'Pelanggan'),
                reference: $movement,
                createdBy: $userId,
            );

            $movement->update(['transaction_id' => $transaction->id]);

            $this->logger->log('deposit.applied', $movement, null, [
                'rental_id' => $lockedRental->id,
                'amount' => $amount,
                'payment_id' => $payment->id,
                'cash_account_id' => $account->id,
                'transaction_id' => $transaction->id,
            ]);

            return $movement->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function validateMovedAt(array $data): CarbonImmutable
    {
        $movedAt = CarbonImmutable::parse((string) ($data['moved_at'] ?? 'now'));

        if ($movedAt->gt(CarbonImmutable::now())) {
            throw ValidationException::withMessages([
                'moved_at' => 'Tanggal transaksi tidak boleh di masa depan.',
            ]);
        }

        return $movedAt;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function activeAccount(array $data): CashAccount
    {
        $account = CashAccount::query()->find((int) ($data['cash_account_id'] ?? 0));

        if (! $account || ! $account->is_active) {
            throw ValidationException::withMessages([
                'cash_account_id' => 'Akun kas tidak ditemukan atau tidak aktif.',
            ]);
        }

        return $account;
    }

    private function nullableNote(mixed $note): ?string
    {
        $trimmed = trim((string) ($note ?? ''));

        return $trimmed !== '' ? $trimmed : null;
    }
}
