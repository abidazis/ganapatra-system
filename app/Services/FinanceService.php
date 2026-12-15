<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\TransactionType;
use App\Models\CashAccount;
use App\Models\FinanceCategory;
use App\Models\Payment;
use App\Models\Transaction;
use App\Models\TransactionAttachment;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class FinanceService
{
    public const CATEGORY_RENT_INCOME = 'Pendapatan Sewa';

    public const CATEGORY_DEPOSIT_IN = 'Deposit Diterima (Titipan)';

    public const CATEGORY_DEPOSIT_OUT = 'Deposit Dikembalikan/Dipakai';

    public function __construct(
        private NumberSequenceService $sequence,
        private ActivityLogger $logger,
    ) {}

    /**
     * Catat transaksi pemasukan otomatis dari pembayaran sewa.
     */
    public function recordPaymentIncome(Payment $payment): Transaction
    {
        $payment->loadMissing('invoice.rental.customer', 'cashAccount');
        $rental = $payment->invoice?->rental;
        $customer = $rental?->customer;

        $attachment = null;

        if ($payment->proof_path) {
            $attachment = $this->attachmentData(
                $payment->proof_path,
                'bukti-pembayaran-'.$payment->id.'.'.pathinfo($payment->proof_path, PATHINFO_EXTENSION),
            );
        }

        return $this->createSystemTransaction(
            prefix: 'TRX',
            date: $payment->paid_at,
            type: TransactionType::Income,
            categoryName: self::CATEGORY_RENT_INCOME,
            categoryType: 'income',
            cashAccountId: (int) $payment->cash_account_id,
            amount: (int) $payment->amount,
            description: 'Pembayaran sewa '.($rental?->code ?? '-').' - '.($customer?->name ?? 'Pelanggan'),
            reference: $payment,
            createdBy: $payment->created_by,
            attachment: $attachment,
        );
    }

    /**
     * Buat transaksi sistem (otomatis) dengan nomor TRX berurutan.
     *
     * @param  array{path: string, original_name: string, mime: string, size: int}|null  $attachment
     */
    public function createSystemTransaction(
        string $prefix,
        CarbonInterface|string $date,
        TransactionType $type,
        string $categoryName,
        string $categoryType,
        int $cashAccountId,
        int $amount,
        string $description,
        Model $reference,
        ?int $createdBy = null,
        ?array $attachment = null,
        ?int $transferAccountId = null,
    ): Transaction {
        $date = CarbonImmutable::parse($date);
        $category = $this->resolveCategory($categoryName, $categoryType);

        $transaction = Transaction::query()->create([
            'code' => $this->sequence->next($prefix, $date),
            'date' => $date->toDateString(),
            'type' => $type->value,
            'finance_category_id' => $category->id,
            'cash_account_id' => $cashAccountId,
            'transfer_account_id' => $transferAccountId,
            'amount' => $amount,
            'description' => $description,
            'reference_type' => $reference::class,
            'reference_id' => $reference->getKey(),
            'is_system' => true,
            'created_by' => $createdBy,
        ]);

        if ($attachment !== null) {
            TransactionAttachment::query()->create([
                'transaction_id' => $transaction->id,
                'path' => $attachment['path'],
                'original_name' => $attachment['original_name'],
                'mime' => $attachment['mime'],
                'size' => $attachment['size'],
            ]);
        }

        return $transaction;
    }

    /**
     * Tandai transaksi void (tanpa hapus fisik). Semua agregat memakai scope notVoided().
     */
    public function voidTransaction(Transaction $transaction, string $reason, ?int $userId = null): Transaction
    {
        if ($transaction->isVoided()) {
            return $transaction;
        }

        $transaction->update([
            'voided_at' => now(),
            'voided_by' => $userId,
            'void_reason' => $reason,
        ]);

        $this->logger->log('transaction.voided', $transaction, ['voided_at' => null], [
            'voided_at' => $transaction->voided_at?->toDateTimeString(),
            'void_reason' => $reason,
        ], $userId);

        return $transaction->refresh();
    }

    /**
     * Saldo akun kas = opening_balance + Σ income − Σ expense ± transfer, tanpa baris void.
     */
    public function accountBalance(CashAccount|int $account): int
    {
        $id = $account instanceof CashAccount ? (int) $account->id : $account;
        $opening = $account instanceof CashAccount
            ? (int) $account->opening_balance
            : (int) CashAccount::query()->whereKey($id)->value('opening_balance');

        $income = (int) Transaction::query()
            ->notVoided()
            ->where('type', TransactionType::Income->value)
            ->where('cash_account_id', $id)
            ->sum('amount');

        $expense = (int) Transaction::query()
            ->notVoided()
            ->where('type', TransactionType::Expense->value)
            ->where('cash_account_id', $id)
            ->sum('amount');

        $transferOut = (int) Transaction::query()
            ->notVoided()
            ->where('type', TransactionType::Transfer->value)
            ->where('cash_account_id', $id)
            ->sum('amount');

        $transferIn = (int) Transaction::query()
            ->notVoided()
            ->where('type', TransactionType::Transfer->value)
            ->where('transfer_account_id', $id)
            ->sum('amount');

        return $opening + $income - $expense - $transferOut + $transferIn;
    }

    public function totalBalance(): int
    {
        return CashAccount::query()->get()->sum(fn (CashAccount $account): int => $this->accountBalance($account));
    }

    /**
     * "Uang masuk baru" yang dipakai laporan: pemasukan yang memengaruhi laba,
     * mengecualikan pembayaran bermetode deposit (yang berpasangan dengan pengeluaran titipan).
     */
    public function newMoneyIn(?CarbonInterface $from = null, ?CarbonInterface $to = null): int
    {
        $depositPaymentIds = Payment::query()
            ->where('method', PaymentMethod::Deposit->value)
            ->select('id');

        return (int) Transaction::query()
            ->notVoided()
            ->where('type', TransactionType::Income->value)
            ->whereHas('financeCategory', fn ($query) => $query->where('affects_profit', true))
            ->where(function ($query) use ($depositPaymentIds): void {
                $query->where('reference_type', '!=', Payment::class)
                    ->orWhereNull('reference_type')
                    ->orWhereNotIn('reference_id', $depositPaymentIds);
            })
            ->when($from, fn ($query) => $query->whereDate('date', '>=', $from->toDateString()))
            ->when($to, fn ($query) => $query->whereDate('date', '<=', $to->toDateString()))
            ->sum('amount');
    }

    /**
     * Transaksi sistem tidak boleh diedit manual.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateManualTransaction(Transaction $transaction, array $data): Transaction
    {
        $this->assertManualEditable($transaction);

        $allowed = array_intersect_key($data, array_flip([
            'date',
            'finance_category_id',
            'cash_account_id',
            'transfer_account_id',
            'amount',
            'description',
        ]));

        $transaction->update($allowed);

        return $transaction->refresh();
    }

    public function deleteManualTransaction(Transaction $transaction): void
    {
        $this->assertManualEditable($transaction);

        $transaction->delete();
    }

    public function assertManualEditable(Transaction $transaction): void
    {
        if ($transaction->is_system) {
            throw ValidationException::withMessages([
                'transaction' => 'Transaksi otomatis (sistem) tidak dapat diedit atau dihapus manual. Koreksi lewat modul sumbernya.',
            ]);
        }
    }

    /**
     * @return array{path: string, original_name: string, mime: string, size: int}
     */
    public function attachmentData(string $path, string $originalName): array
    {
        $disk = Storage::disk('private');
        $mime = 'application/octet-stream';
        $size = 0;

        try {
            if ($disk->exists($path)) {
                $mime = $disk->mimeType($path) ?: $mime;
                $size = (int) $disk->size($path);
            }
        } catch (\Throwable) {
            // Biarkan nilai bawaan bila metadata disk tidak tersedia.
        }

        return [
            'path' => $path,
            'original_name' => $originalName,
            'mime' => $mime,
            'size' => $size,
        ];
    }

    private function resolveCategory(string $name, string $type): FinanceCategory
    {
        $category = FinanceCategory::query()
            ->where('name', $name)
            ->where('type', $type)
            ->first();

        if ($category) {
            return $category;
        }

        return FinanceCategory::query()->create([
            'name' => $name,
            'type' => $type,
            'is_system' => true,
            'affects_profit' => ! in_array($name, [self::CATEGORY_DEPOSIT_IN, self::CATEGORY_DEPOSIT_OUT], true),
        ]);
    }
}
