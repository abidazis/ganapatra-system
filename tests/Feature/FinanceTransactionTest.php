<?php

namespace Tests\Feature;

use App\Enums\TransactionType;
use App\Models\ActivityLog;
use App\Models\CashAccount;
use App\Models\FinanceCategory;
use App\Models\Setting;
use App\Models\Transaction;
use App\Services\FinanceCategoryService;
use App\Services\FinancePeriod;
use App\Services\FinanceService;
use App\Services\TransactionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithCatalogData;
use Tests\TestCase;

class FinanceTransactionTest extends TestCase
{
    use InteractsWithCatalogData;
    use RefreshDatabase;

    private FinanceService $finance;

    private TransactionService $transactions;

    private CashAccount $cash;

    private CashAccount $bank;

    private FinanceCategory $incomeCategory;

    private FinanceCategory $expenseCategory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();
        $this->seedFinanceMasterData();
        $this->actingAs($this->makeUserWithRole('keuangan'));

        $this->finance = app(FinanceService::class);
        $this->transactions = app(TransactionService::class);
        $this->cash = CashAccount::query()->where('name', 'Kas Tunai')->firstOrFail();
        $this->bank = CashAccount::query()->where('name', 'Bank')->firstOrFail();
        $this->cash->update(['opening_balance' => 100000]);
        $this->bank->update(['opening_balance' => 0]);

        $this->incomeCategory = FinanceCategory::query()->where('name', 'Lain-lain')->where('type', 'income')->firstOrFail();
        $this->expenseCategory = FinanceCategory::query()->where('name', 'Operasional')->where('type', 'expense')->firstOrFail();
    }

    public function test_manual_create_edit_void_are_logged_and_void_requires_reason(): void
    {
        $income = $this->createManual('income', 40000, $this->cash->id, $this->incomeCategory->id, 'Pemasukan manual uji log');
        $this->assertStringStartsWith('TRX/'.now()->format('Y/m').'/', $income->code);
        $this->assertFalse($income->is_system);
        $this->assertSame(140000, $this->finance->accountBalance($this->cash));

        $expense = $this->createManual('expense', 25000, $this->cash->id, $this->expenseCategory->id, 'Pengeluaran manual uji log');
        $this->assertSame(115000, $this->finance->accountBalance($this->cash));

        // Edit: nilai lama dan baru tercatat.
        $updated = $this->transactions->updateManual($expense, [
            'date' => now()->toDateString(),
            'type' => 'expense',
            'amount' => 30000,
            'description' => 'Pengeluaran manual uji log setelah koreksi',
            'cash_account_id' => $this->cash->id,
            'finance_category_id' => $this->expenseCategory->id,
        ], auth()->id());

        $this->assertSame(30000, $updated->amount);
        $this->assertSame(110000, $this->finance->accountBalance($this->cash));

        $log = ActivityLog::query()->where('action', 'transaction.updated')->latest('id')->firstOrFail();
        $this->assertSame(25000, $log->old_values['amount']);
        $this->assertSame(30000, $log->new_values['amount']);
        $this->assertSame('Pengeluaran manual uji log', $log->old_values['description']);

        // Void wajib alasan.
        try {
            $this->transactions->voidManual($updated, '   ', auth()->id());
            $this->fail('Void tanpa alasan seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('void_reason', $exception->errors());
        }
        $this->assertNull($updated->refresh()->voided_at);

        $voided = $this->transactions->voidManual($updated, 'Koreksi salah input', auth()->id());
        $this->assertNotNull($voided->voided_at);
        $this->assertSame('Koreksi salah input', $voided->void_reason);
        $this->assertSame(140000, $this->finance->accountBalance($this->cash));
        $this->assertDatabaseHas('activity_logs', ['action' => 'transaction.voided', 'subject_id' => $voided->id]);

        // Transaksi void tidak bisa diedit/di-void lagi; tidak ada hapus fisik.
        try {
            $this->transactions->updateManual($voided, [
                'date' => now()->toDateString(),
                'type' => 'expense',
                'amount' => 1000,
                'description' => 'Mencoba mengubah transaksi yang sudah void',
                'cash_account_id' => $this->cash->id,
                'finance_category_id' => $this->expenseCategory->id,
            ], auth()->id());
            $this->fail('Transaksi void seharusnya tidak dapat diedit.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('transaction', $exception->errors());
        }
        $this->assertDatabaseHas('transactions', ['id' => $voided->id]);
    }

    public function test_validation_rejects_system_category_future_date_zero_amount_and_short_description(): void
    {
        $systemCategory = FinanceCategory::query()->where('name', 'Pendapatan Sewa')->where('type', 'income')->firstOrFail();
        $this->assertFalse($systemCategory->allow_manual);

        try {
            $this->createManual('income', 10000, $this->cash->id, $systemCategory->id, 'Coba pakai kategori sistem manual');
            $this->fail('Kategori allow_manual=false seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('otomatis', $exception->errors()['finance_category_id'][0] ?? '');
        }

        try {
            $this->createManual('income', 10000, $this->cash->id, $this->incomeCategory->id, 'Tanggal masa depan uji', now()->addDay()->toDateString());
            $this->fail('Tanggal masa depan seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('masa depan', $exception->errors()['date'][0] ?? '');
        }

        try {
            $this->createManual('income', 0, $this->cash->id, $this->incomeCategory->id, 'Nominal nol seharusnya ditolak');
            $this->fail('Nominal 0 seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
        }

        try {
            $this->createManual('income', 10000, $this->cash->id, $this->incomeCategory->id, 'Pendek');
            $this->fail('Deskripsi pendek seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('description', $exception->errors());
        }

        try {
            $this->createManual('income', 10000, $this->cash->id, $this->expenseCategory->id, 'Kategori tidak sesuai tipe transaksi');
            $this->fail('Kategori tipe tidak sesuai seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('tidak sesuai', $exception->errors()['finance_category_id'][0] ?? '');
        }

        // Request HTTP juga menolak tanggal masa depan.
        $this->post(route('admin.finance.transactions.store'), [
            'type' => 'income',
            'date' => now()->addDay()->toDateString(),
            'amount' => 10000,
            'description' => 'Transaksi tanggal masa depan via HTTP',
            'cash_account_id' => $this->cash->id,
            'finance_category_id' => $this->incomeCategory->id,
        ])->assertSessionHasErrors('date');
    }

    public function test_negative_balance_is_rejected_unless_setting_enabled_and_accounts_are_locked(): void
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->createManual('expense', 60000, $this->cash->id, $this->expenseCategory->id, 'Pengeluaran pertama enam puluh ribu');

        $queries = collect(DB::getQueryLog())->pluck('query')->map(fn ($sql): string => strtolower((string) $sql));
        $this->assertTrue(
            $queries->contains(fn (string $sql): bool => str_contains($sql, 'cash_accounts') && str_contains($sql, 'for update')),
            'Transaksi manual harus mengunci baris cash_accounts sebelum menghitung saldo.',
        );

        try {
            $this->createManual('expense', 50000, $this->cash->id, $this->expenseCategory->id, 'Pengeluaran kedua melebihi saldo');
            $this->fail('Dua operasi berurutan yang melebihi saldo seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('tidak mencukupi', $exception->errors()['amount'][0] ?? '');
        }
        $this->assertSame(40000, $this->finance->accountBalance($this->cash));

        // Void pemasukan juga tidak boleh membuat saldo negatif.
        $profit = $this->makeCashAccount(['name' => 'Kas Laba', 'opening_balance' => 0]);
        $income = $this->createManual('income', 50000, $profit->id, $this->incomeCategory->id, 'Pemasukan untuk uji void negatif');
        $this->createManual('expense', 40000, $profit->id, $this->expenseCategory->id, 'Pengeluaran untuk uji void negatif');

        try {
            $this->transactions->voidManual($income, 'Void membuat saldo negatif', auth()->id());
            $this->fail('Void pemasukan yang membuat saldo negatif seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('tidak mencukupi', $exception->errors()['void_reason'][0] ?? '');
        }
        $this->assertNull($income->refresh()->voided_at);
        $this->assertSame(10000, $this->finance->accountBalance($profit));

        // Bila setting diizinkan, saldo negatif boleh.
        Setting::set('finance.allow_negative_balance', 1);

        $this->createManual('expense', 50000, $this->cash->id, $this->expenseCategory->id, 'Pengeluaran melebihi saldo diizinkan');
        $this->assertSame(-10000, $this->finance->accountBalance($this->cash));

        $this->transactions->voidManual($income, 'Void boleh saat saldo negatif diizinkan', auth()->id());
        $this->assertSame(-40000, $this->finance->accountBalance($profit));
    }

    public function test_transfer_rules_balances_and_exclusion_from_profit(): void
    {
        try {
            $this->transactions->createManual([
                'type' => 'transfer',
                'date' => now()->toDateString(),
                'amount' => 10000,
                'description' => 'Transfer ke akun yang sama seharusnya ditolak',
                'cash_account_id' => $this->cash->id,
                'transfer_account_id' => $this->cash->id,
            ], auth()->id());
            $this->fail('Transfer ke akun yang sama seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('berbeda', $exception->errors()['transfer_account_id'][0] ?? '');
        }

        $transfer = $this->transactions->createManual([
            'type' => 'transfer',
            'date' => now()->toDateString(),
            'amount' => 40000,
            'description' => 'Transfer antar akun uji saldo dan laba',
            'cash_account_id' => $this->cash->id,
            'transfer_account_id' => $this->bank->id,
        ], auth()->id());

        $this->assertSame(60000, $this->finance->accountBalance($this->cash));
        $this->assertSame(40000, $this->finance->accountBalance($this->bank));
        $this->assertNull($transfer->finance_category_id);

        $summary = $this->finance->periodSummary(FinancePeriod::fromRequest([]));
        $this->assertSame(0, $summary['income']);
        $this->assertSame(0, $summary['expense']);
        $this->assertSame(0, $summary['net']);

        // Transfer melebihi saldo asal ditolak.
        try {
            $this->transactions->createManual([
                'type' => 'transfer',
                'date' => now()->toDateString(),
                'amount' => 70000,
                'description' => 'Transfer melebihi saldo asal seharusnya ditolak',
                'cash_account_id' => $this->cash->id,
                'transfer_account_id' => $this->bank->id,
            ], auth()->id());
            $this->fail('Transfer melebihi saldo asal seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('tidak mencukupi', $exception->errors()['amount'][0] ?? '');
        }

        // Void transfer menolak bila akun tujuan sudah tidak cukup saldonya.
        $this->transactions->createManual([
            'type' => 'expense',
            'date' => now()->toDateString(),
            'amount' => 40000,
            'description' => 'Pengeluaran dari bank menghabiskan saldo tujuan transfer',
            'cash_account_id' => $this->bank->id,
            'finance_category_id' => $this->expenseCategory->id,
        ], auth()->id());
        $this->assertSame(0, $this->finance->accountBalance($this->bank));

        try {
            $this->transactions->voidManual($transfer, 'Void transfer tidak boleh membuat tujuan negatif', auth()->id());
            $this->fail('Void transfer yang membuat saldo tujuan negatif seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('tidak mencukupi', $exception->errors()['void_reason'][0] ?? '');
        }
        $this->assertNull($transfer->refresh()->voided_at);
    }

    public function test_system_transaction_cannot_be_edited_or_voided_through_manual_module(): void
    {
        $category = FinanceCategory::query()->where('name', 'Pendapatan Sewa')->where('type', 'income')->firstOrFail();
        $system = $this->finance->createSystemTransaction(
            prefix: 'TRX',
            date: now(),
            type: TransactionType::Income,
            categoryName: 'Pendapatan Sewa',
            categoryType: 'income',
            cashAccountId: $this->cash->id,
            amount: 15000,
            description: 'Transaksi sistem uji kunci manual',
            reference: $this->cash,
        );

        $this->assertTrue($system->is_system);
        $this->assertSame($category->id, $system->finance_category_id);

        try {
            $this->transactions->updateManual($system, [
                'date' => now()->toDateString(),
                'type' => 'income',
                'amount' => 20000,
                'description' => 'Mengubah transaksi sistem seharusnya ditolak',
                'cash_account_id' => $this->cash->id,
                'finance_category_id' => $category->id,
            ], auth()->id());
            $this->fail('Transaksi sistem seharusnya tidak bisa diedit manual.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('sistem', strtolower($exception->errors()['transaction'][0] ?? ''));
        }

        try {
            $this->transactions->voidManual($system, 'Void transaksi sistem', auth()->id());
            $this->fail('Transaksi sistem seharusnya tidak bisa di-void manual.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('sistem', strtolower($exception->errors()['transaction'][0] ?? ''));
        }

        $this->assertNull($system->refresh()->voided_at);

        // Lewat UI/route manual juga ditolak 403.
        $this->get(route('admin.finance.transactions.edit', $system))->assertForbidden();
        $this->post(route('admin.finance.transactions.void', $system), ['void_reason' => 'Coba lewat HTTP'])->assertForbidden();
        $this->get(route('admin.finance.transactions.show', $system))->assertOk();
    }

    public function test_finance_category_service_locks_system_categories_and_handles_usage(): void
    {
        $service = app(FinanceCategoryService::class);
        $system = FinanceCategory::query()->where('name', 'Pendapatan Sewa')->firstOrFail();

        foreach ([
            fn () => $service->update($system, ['name' => 'Ubah Sistem']),
            fn () => $service->delete($system),
        ] as $illegal) {
            try {
                $illegal();
                $this->fail('Kategori sistem seharusnya terkunci.');
            } catch (ValidationException $exception) {
                $this->assertStringContainsString('terkunci', $exception->errors()['category'][0] ?? '');
            }
        }

        $custom = $service->create(['name' => 'Sewa Alat Uji', 'type' => 'expense', 'affects_profit' => true, 'is_active' => true]);
        $this->assertFalse($custom->is_system);
        $this->assertTrue($custom->allow_manual);

        $this->createManual('expense', 5000, $this->cash->id, $custom->id, 'Pemakaian kategori kustom uji hapus');

        try {
            $service->delete($custom);
            $this->fail('Kategori terpakai seharusnya tidak dapat dihapus.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('sudah dipakai', $exception->errors()['category'][0] ?? '');
        }

        $service->update($custom, ['name' => 'Sewa Alat Uji', 'type' => 'expense', 'affects_profit' => true, 'is_active' => false]);

        try {
            $this->createManual('expense', 5000, $this->cash->id, $custom->id, 'Kategori nonaktif seharusnya ditolak');
            $this->fail('Kategori nonaktif seharusnya ditolak untuk transaksi manual.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('tidak aktif', $exception->errors()['finance_category_id'][0] ?? '');
        }

        $unused = $service->create(['name' => 'Kategori Kosong Uji', 'type' => 'income', 'affects_profit' => true]);
        $service->delete($unused);
        $this->assertDatabaseMissing('finance_categories', ['id' => $unused->id]);
    }

    public function test_http_index_creates_filters_and_totals(): void
    {
        $income = $this->createManual('income', 40000, $this->cash->id, $this->incomeCategory->id, 'Pemasukan HTTP filter uji');
        $expense = $this->createManual('expense', 10000, $this->cash->id, $this->expenseCategory->id, 'Pengeluaran HTTP filter uji');
        $voided = $this->createManual('income', 70000, $this->cash->id, $this->incomeCategory->id, 'Pemasukan void HTTP filter uji');
        $this->transactions->voidManual($voided, 'Void uji filter', auth()->id());

        $this->get(route('admin.finance.transactions.index'))
            ->assertOk()
            ->assertSee($income->code)
            ->assertSee($expense->code)
            ->assertSee('Rp 40.000')
            ->assertSee('Rp 10.000')
            ->assertSee('Rp 30.000')
            ->assertSee('Tanpa bukti');

        $this->get(route('admin.finance.transactions.create'))->assertOk();
        $this->get(route('admin.finance.transactions.show', $income))->assertOk()->assertSee($income->code);
    }

    public function test_http_create_update_and_void_transaction_flow(): void
    {
        $store = $this->post(route('admin.finance.transactions.store'), [
            'type' => 'income',
            'date' => now()->toDateString(),
            'amount' => 25000,
            'description' => 'Pemasukan manual lewat form HTTP uji',
            'cash_account_id' => $this->cash->id,
            'finance_category_id' => $this->incomeCategory->id,
        ]);
        $transaction = Transaction::query()->latest('id')->firstOrFail();
        $store->assertRedirect(route('admin.finance.transactions.show', $transaction));

        $this->get(route('admin.finance.transactions.edit', $transaction))->assertOk();

        $update = $this->put(route('admin.finance.transactions.update', $transaction), [
            'type' => 'expense',
            'date' => now()->toDateString(),
            'amount' => 20000,
            'description' => 'Pengeluaran manual hasil ubah lewat form HTTP',
            'cash_account_id' => $this->cash->id,
            'finance_category_id' => $this->expenseCategory->id,
        ]);
        $update->assertRedirect(route('admin.finance.transactions.show', $transaction));
        $this->assertSame('expense', $transaction->refresh()->type->value);
        $this->assertSame(20000, $transaction->amount);

        $void = $this->post(route('admin.finance.transactions.void', $transaction), [
            'void_reason' => 'Void transaksi lewat form HTTP',
        ]);
        $void->assertRedirect(route('admin.finance.transactions.show', $transaction));
        $this->assertNotNull($transaction->refresh()->voided_at);
    }

    private function createManual(
        string $type,
        int $amount,
        int $accountId,
        int $categoryId,
        string $description,
        ?string $date = null,
    ): Transaction {
        return $this->transactions->createManual([
            'type' => $type,
            'date' => $date ?? now()->toDateString(),
            'amount' => $amount,
            'description' => $description,
            'cash_account_id' => $accountId,
            'finance_category_id' => $categoryId,
        ], auth()->id());
    }
}
