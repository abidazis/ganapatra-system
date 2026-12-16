<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\RentalStatus;
use App\Enums\TransactionType;
use App\Models\CashAccount;
use App\Models\FinanceCategory;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\TransactionAttachment;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class FinanceService
{
    public const CATEGORY_RENT_INCOME = 'Pendapatan Sewa';

    public const CATEGORY_DEPOSIT_IN = 'Deposit Diterima (Titipan)';

    public const CATEGORY_DEPOSIT_OUT = 'Deposit Dikembalikan/Dipakai';

    public const CATEGORY_REFUND = 'Pengembalian Pembayaran Sewa';

    public function __construct(
        private NumberSequenceService $sequence,
        private ActivityLogger $logger,
        private ShareLiabilityProvider $shareLiability,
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
     * Saldo akun diperiksa ulang: void pemasukan/transfer mengurangi saldo akun tujuan.
     */
    public function voidTransaction(Transaction $transaction, string $reason, ?int $userId = null): Transaction
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages([
                'void_reason' => 'Alasan pembatalan transaksi wajib diisi.',
            ]);
        }

        return DB::transaction(function () use ($transaction, $reason, $userId): Transaction {
            $locked = Transaction::query()->whereKey($transaction->id)->lockForUpdate()->firstOrFail();

            if ($locked->isVoided()) {
                return $locked;
            }

            $this->assertPeriodOpen($locked->date, 'date');

            $deltas = [];

            if ($locked->type === TransactionType::Income) {
                $deltas[(int) $locked->cash_account_id] = -1 * (int) $locked->amount;
            } elseif ($locked->type === TransactionType::Expense) {
                $deltas[(int) $locked->cash_account_id] = (int) $locked->amount;
            } elseif ($locked->type === TransactionType::Transfer && $locked->transfer_account_id) {
                $deltas[(int) $locked->cash_account_id] = (int) $locked->amount;
                $deltas[(int) $locked->transfer_account_id] = -1 * (int) $locked->amount;
            }

            if ($deltas !== []) {
                $this->lockAccountsAndAssertBalances($deltas, 'void_reason');
            }

            $locked->update([
                'voided_at' => now(),
                'voided_by' => $userId,
                'void_reason' => $reason,
            ]);

            $this->logger->log('transaction.voided', $locked, ['voided_at' => null], [
                'voided_at' => $locked->voided_at?->toDateTimeString(),
                'void_reason' => $reason,
            ], $userId);

            return $locked->refresh();
        });
    }

    public function lockedUntil(): ?CarbonImmutable
    {
        $value = Setting::get('finance.locked_until');

        if ($value === null || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse((string) $value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    public function allowNegativeBalance(): bool
    {
        return (bool) Setting::get('finance.allow_negative_balance', false);
    }

    public function requireProofExpense(): bool
    {
        return (bool) Setting::get('finance.require_proof_expense', false);
    }

    /**
     * Tolak aksi finansial bertanggal <= finance.locked_until.
     */
    public function assertPeriodOpen(CarbonInterface|string|null $date, string $field = 'date'): void
    {
        if ($date === null || $date === '') {
            return;
        }

        $locked = $this->lockedUntil();

        if ($locked === null) {
            return;
        }

        $value = CarbonImmutable::parse($date)->startOfDay();

        if ($value->lte($locked)) {
            throw ValidationException::withMessages([
                $field => 'Tanggal '.$value->format('d M Y').' berada dalam periode keuangan yang dikunci hingga '.$locked->format('d M Y').'.',
            ]);
        }
    }

    /**
     * Kunci baris akun kas urut id naik lalu pastikan saldo setelah perubahan tidak negatif.
     *
     * @param  array<int, int>  $deltas  account_id => perubahan saldo (negatif = berkurang)
     * @return array<int, CashAccount>
     */
    public function lockAccountsAndAssertBalances(array $deltas, string $field = 'amount'): array
    {
        $deltas = array_filter($deltas, fn (int $delta, int|string $id): bool => $id > 0 && $delta !== 0, ARRAY_FILTER_USE_BOTH);

        if ($deltas === []) {
            return [];
        }

        $ids = array_map('intval', array_keys($deltas));
        sort($ids);

        $accounts = CashAccount::query()
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        if (! $this->allowNegativeBalance()) {
            foreach ($deltas as $id => $delta) {
                if ($delta >= 0) {
                    continue;
                }

                $account = $accounts->get((int) $id);

                if (! $account) {
                    continue;
                }

                $after = $this->accountBalance($account) + $delta;

                if ($after < 0) {
                    throw ValidationException::withMessages([
                        $field => 'Saldo akun kas '.$account->name.' tidak mencukupi (saldo '.rupiah($this->accountBalance($account)).', dibutuhkan '.rupiah(abs($delta)).').',
                    ]);
                }
            }
        }

        return $accounts->all();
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

        throw ValidationException::withMessages([
            'transaction' => 'Transaksi tidak dapat dihapus fisik. Gunakan pembatalan (void) dengan alasan.',
        ]);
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

    // ---------------------------------------------------------------------
    // Dashboard keuangan (agregat di SQL, kompatibel MySQL 5.7 / MariaDB 10.4)
    // ---------------------------------------------------------------------

    /**
     * @return array{income: int, expense: int, net: int}
     */
    public function periodSummary(FinancePeriod $period): array
    {
        $rows = DB::table('transactions')
            ->join('finance_categories', 'finance_categories.id', '=', 'transactions.finance_category_id')
            ->whereNull('transactions.deleted_at')
            ->whereNull('transactions.voided_at')
            ->whereIn('transactions.type', [TransactionType::Income->value, TransactionType::Expense->value])
            ->where('finance_categories.affects_profit', true)
            ->whereBetween('transactions.date', [$period->fromDate(), $period->toDate()])
            ->groupBy('transactions.type')
            ->selectRaw('transactions.type as type, SUM(transactions.amount) as total')
            ->pluck('total', 'type');

        $income = (int) ($rows[TransactionType::Income->value] ?? 0);
        $expense = (int) ($rows[TransactionType::Expense->value] ?? 0);

        return ['income' => $income, 'expense' => $expense, 'net' => $income - $expense];
    }

    /**
     * Saldo akun aktif dihitung massal (grouped SQL) tanpa N+1.
     *
     * @return array{total: int, accounts: list<array{id: int, name: string, type: string, balance: int}>}
     */
    public function cashBalances(): array
    {
        $accounts = CashAccount::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'type', 'opening_balance']);

        if ($accounts->isEmpty()) {
            return ['total' => 0, 'accounts' => []];
        }

        $ids = $accounts->pluck('id')->map(fn ($id): int => (int) $id)->all();

        $base = DB::table('transactions')
            ->whereNull('deleted_at')
            ->whereNull('voided_at');

        $income = (clone $base)
            ->where('type', TransactionType::Income->value)
            ->whereIn('cash_account_id', $ids)
            ->groupBy('cash_account_id')
            ->selectRaw('cash_account_id, SUM(amount) as total')
            ->pluck('total', 'cash_account_id');

        $expense = (clone $base)
            ->where('type', TransactionType::Expense->value)
            ->whereIn('cash_account_id', $ids)
            ->groupBy('cash_account_id')
            ->selectRaw('cash_account_id, SUM(amount) as total')
            ->pluck('total', 'cash_account_id');

        $transferOut = (clone $base)
            ->where('type', TransactionType::Transfer->value)
            ->whereIn('cash_account_id', $ids)
            ->groupBy('cash_account_id')
            ->selectRaw('cash_account_id, SUM(amount) as total')
            ->pluck('total', 'cash_account_id');

        $transferIn = (clone $base)
            ->where('type', TransactionType::Transfer->value)
            ->whereIn('transfer_account_id', $ids)
            ->groupBy('transfer_account_id')
            ->selectRaw('transfer_account_id, SUM(amount) as total')
            ->pluck('total', 'transfer_account_id');

        $rows = [];
        $total = 0;

        foreach ($accounts as $account) {
            $id = (int) $account->id;
            $balance = (int) $account->opening_balance
                + (int) ($income[$id] ?? 0)
                - (int) ($expense[$id] ?? 0)
                - (int) ($transferOut[$id] ?? 0)
                + (int) ($transferIn[$id] ?? 0);

            $total += $balance;
            $rows[] = [
                'id' => $id,
                'name' => (string) $account->name,
                'type' => $account->type?->label() ?? '-',
                'balance' => $balance,
            ];
        }

        return ['total' => $total, 'accounts' => $rows];
    }

    /**
     * @return array{total: int, overdue_count: int, overdue_total: int}
     */
    public function receivables(): array
    {
        $base = fn () => DB::table('invoices')
            ->join('rentals', 'rentals.id', '=', 'invoices.rental_id')
            ->whereNull('rentals.deleted_at')
            ->where('rentals.status', '!=', RentalStatus::Cancelled->value)
            ->whereIn('invoices.status', [InvoiceStatus::Unpaid->value, InvoiceStatus::Partial->value]);

        $total = (int) $base()->selectRaw('COALESCE(SUM(invoices.total - invoices.paid), 0) as total')->value('total');

        $overdue = $base()
            ->whereDate('invoices.due_date', '<', CarbonImmutable::today()->toDateString())
            ->selectRaw('COUNT(*) as jumlah, COALESCE(SUM(invoices.total - invoices.paid), 0) as total')
            ->first();

        return [
            'total' => $total,
            'overdue_count' => (int) ($overdue->jumlah ?? 0),
            'overdue_total' => (int) ($overdue->total ?? 0),
        ];
    }

    public function heldDepositTotal(): int
    {
        $row = DB::table('deposit_movements')
            ->whereNull('voided_at')
            ->selectRaw(
                "COALESCE(SUM(CASE WHEN type = 'received' THEN amount ELSE 0 END), 0) - COALESCE(SUM(CASE WHEN type IN ('refunded', 'applied') THEN amount ELSE 0 END), 0) as total"
            )
            ->first();

        return (int) ($row->total ?? 0);
    }

    public function shareLiability(): int
    {
        return $this->shareLiability->unpaidLiability();
    }

    /**
     * Arus pemasukan vs pengeluaran 12 bulan terakhir (hanya kategori laba).
     *
     * @return list<array{key: string, label: string, income: int, expense: int}>
     */
    public function monthlyFlow(int $months = 12): array
    {
        $start = CarbonImmutable::today()->startOfMonth()->subMonths($months - 1);

        $rows = DB::table('transactions')
            ->join('finance_categories', 'finance_categories.id', '=', 'transactions.finance_category_id')
            ->whereNull('transactions.deleted_at')
            ->whereNull('transactions.voided_at')
            ->whereIn('transactions.type', [TransactionType::Income->value, TransactionType::Expense->value])
            ->where('finance_categories.affects_profit', true)
            ->whereDate('transactions.date', '>=', $start->toDateString())
            ->groupByRaw("DATE_FORMAT(transactions.date, '%Y-%m'), transactions.type")
            ->selectRaw("DATE_FORMAT(transactions.date, '%Y-%m') as ym, transactions.type as type, SUM(transactions.amount) as total")
            ->get();

        $map = [];

        foreach ($rows as $row) {
            $map[$row->ym][$row->type] = (int) $row->total;
        }

        $result = [];

        for ($i = 0; $i < $months; $i++) {
            $month = $start->addMonthsNoOverflow($i);
            $key = $month->format('Y-m');

            $result[] = [
                'key' => $key,
                'label' => $month->format('M Y'),
                'income' => (int) ($map[$key][TransactionType::Income->value] ?? 0),
                'expense' => (int) ($map[$key][TransactionType::Expense->value] ?? 0),
            ];
        }

        return $result;
    }

    /**
     * Pengeluaran (kategori laba) pada periode terpilih, per kategori.
     *
     * @return list<array{name: string, total: int}>
     */
    public function expenseByCategory(FinancePeriod $period): array
    {
        return DB::table('transactions')
            ->join('finance_categories', 'finance_categories.id', '=', 'transactions.finance_category_id')
            ->whereNull('transactions.deleted_at')
            ->whereNull('transactions.voided_at')
            ->where('transactions.type', TransactionType::Expense->value)
            ->where('finance_categories.affects_profit', true)
            ->whereBetween('transactions.date', [$period->fromDate(), $period->toDate()])
            ->groupBy('finance_categories.id', 'finance_categories.name')
            ->selectRaw('finance_categories.name as name, SUM(transactions.amount) as total')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row): array => ['name' => (string) $row->name, 'total' => (int) $row->total])
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function latestTransactions(int $limit = 10): array
    {
        return Transaction::query()
            ->with(['financeCategory:id,name', 'cashAccount:id,name', 'transferAccount:id,name'])
            ->withCount('attachments')
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn (Transaction $transaction): array => [
                'id' => (int) $transaction->id,
                'code' => (string) $transaction->code,
                'date' => $transaction->date?->format('Y-m-d'),
                'type' => $transaction->type?->value,
                'type_label' => $transaction->type?->label() ?? '-',
                'category' => $transaction->financeCategory?->name ?? '-',
                'account' => $transaction->type === TransactionType::Transfer
                    ? ($transaction->cashAccount?->name ?? '-').' → '.($transaction->transferAccount?->name ?? '-')
                    : ($transaction->cashAccount?->name ?? '-'),
                'description' => (string) $transaction->description,
                'amount' => (int) $transaction->amount,
                'is_system' => (bool) $transaction->is_system,
                'is_voided' => $transaction->isVoided(),
                'attachments_count' => (int) $transaction->attachments_count,
            ])
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function overdueInvoices(int $limit = 10): array
    {
        return DB::table('invoices')
            ->join('rentals', 'rentals.id', '=', 'invoices.rental_id')
            ->leftJoin('customers', 'customers.id', '=', 'rentals.customer_id')
            ->whereNull('rentals.deleted_at')
            ->where('rentals.status', '!=', RentalStatus::Cancelled->value)
            ->whereIn('invoices.status', [InvoiceStatus::Unpaid->value, InvoiceStatus::Partial->value])
            ->whereDate('invoices.due_date', '<', CarbonImmutable::today()->toDateString())
            ->orderBy('invoices.due_date')
            ->limit($limit)
            ->get([
                'invoices.id',
                'invoices.number',
                'invoices.due_date',
                'invoices.total',
                'invoices.paid',
                'rentals.code as rental_code',
                'customers.name as customer_name',
            ])
            ->map(fn ($row): array => [
                'id' => (int) $row->id,
                'number' => (string) $row->number,
                'due_date' => (string) $row->due_date,
                'remaining' => max(0, (int) $row->total - (int) $row->paid),
                'rental_code' => (string) $row->rental_code,
                'customer_name' => (string) ($row->customer_name ?? '-'),
            ])
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function upcomingReturns(int $limit = 10): array
    {
        $until = CarbonImmutable::today()->addDays(7)->toDateString();

        return DB::table('rentals')
            ->leftJoin('customers', 'customers.id', '=', 'rentals.customer_id')
            ->whereNull('rentals.deleted_at')
            ->where('rentals.status', RentalStatus::PickedUp->value)
            ->whereDate('rentals.end_date', '<=', $until)
            ->orderBy('rentals.end_date')
            ->limit($limit)
            ->get([
                'rentals.id',
                'rentals.code',
                'rentals.end_date',
                'customers.name as customer_name',
            ])
            ->map(fn ($row): array => [
                'id' => (int) $row->id,
                'code' => (string) $row->code,
                'end_date' => (string) $row->end_date,
                'customer_name' => (string) ($row->customer_name ?? '-'),
            ])
            ->all();
    }

    /**
     * Data dashboard lengkap. Detail sensitif hanya diisi bila diizinkan.
     *
     * @return array<string, mixed>
     */
    public function dashboard(
        FinancePeriod $period,
        bool $canViewTransactions = false,
        bool $canViewInvoices = false,
        bool $canViewRentals = false,
    ): array {
        $summary = $this->periodSummary($period);
        $cash = $this->cashBalances();
        $receivables = $this->receivables();
        $heldDeposit = $this->heldDepositTotal();
        $shareLiability = $this->shareLiability();

        return [
            'period' => $period,
            'summary' => $summary,
            'cash' => $cash,
            'receivables' => $receivables,
            'held_deposit' => $heldDeposit,
            'share_liability' => $shareLiability,
            'net_common_cash' => $cash['total'] - $shareLiability - $heldDeposit,
            'monthly_flow' => $this->monthlyFlow(12),
            'expense_by_category' => $this->expenseByCategory($period),
            'latest_transactions' => $canViewTransactions ? $this->latestTransactions(10) : [],
            'overdue_invoices' => $canViewInvoices ? $this->overdueInvoices(10) : [],
            'upcoming_returns' => $canViewRentals ? $this->upcomingReturns(10) : [],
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
            'allow_manual' => false,
        ]);
    }
}
