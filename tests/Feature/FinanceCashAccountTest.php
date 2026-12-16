<?php

namespace Tests\Feature;

use App\Enums\TransactionType;
use App\Models\ActivityLog;
use App\Models\CashAccount;
use App\Models\FinanceCategory;
use App\Models\Transaction;
use App\Models\User;
use App\Services\CashAccountService;
use App\Services\FinancePeriod;
use App\Services\FinanceService;
use App\Services\TransactionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithCatalogData;
use Tests\TestCase;

class FinanceCashAccountTest extends TestCase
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
        $this->bank->update(['opening_balance' => 50000]);

        $this->incomeCategory = FinanceCategory::query()->where('name', 'Lain-lain')->where('type', 'income')->firstOrFail();
        $this->expenseCategory = FinanceCategory::query()->where('name', 'Operasional')->where('type', 'expense')->firstOrFail();
    }

    public function test_account_balance_counts_opening_income_expense_transfer_and_void(): void
    {
        $this->assertSame(100000, $this->finance->accountBalance($this->cash));
        $this->assertSame(50000, $this->finance->accountBalance($this->bank));

        $income = $this->makeManual('income', 40000, $this->cash->id, $this->incomeCategory->id);
        $this->assertSame(140000, $this->finance->accountBalance($this->cash));

        $expense = $this->makeManual('expense', 20000, $this->cash->id, $this->expenseCategory->id);
        $this->assertSame(120000, $this->finance->accountBalance($this->cash));

        $transfer = $this->transactions->createManual([
            'type' => 'transfer',
            'date' => now()->toDateString(),
            'amount' => 30000,
            'description' => 'Pindah kas ke bank untuk operasional',
            'cash_account_id' => $this->cash->id,
            'transfer_account_id' => $this->bank->id,
        ], auth()->id());

        $this->assertNull($transfer->finance_category_id);
        $this->assertSame(90000, $this->finance->accountBalance($this->cash));
        $this->assertSame(80000, $this->finance->accountBalance($this->bank));
        $this->assertSame(170000, $this->finance->totalBalance());

        // Void pengeluaran mengembalikan saldo.
        $this->transactions->voidManual($expense, 'Salah catat pengeluaran', auth()->id());
        $this->assertSame(110000, $this->finance->accountBalance($this->cash));

        // Void transfer mengembalikan saldo asal dan mengurangi tujuan.
        $this->transactions->voidManual($transfer, 'Salah transfer', auth()->id());
        $this->assertSame(140000, $this->finance->accountBalance($this->cash));
        $this->assertSame(50000, $this->finance->accountBalance($this->bank));

        // Void pemasukan mengurangi saldo.
        $this->transactions->voidManual($income, 'Salah input pemasukan', auth()->id());
        $this->assertSame(100000, $this->finance->accountBalance($this->cash));
    }

    public function test_deposit_category_affects_cash_balance_even_though_not_profit(): void
    {
        $depositCategory = FinanceCategory::query()
            ->where('name', 'Deposit Diterima (Titipan)')
            ->where('type', 'income')
            ->firstOrFail();

        $this->assertFalse($depositCategory->affects_profit);

        Transaction::query()->create([
            'code' => 'TRX/2026/12/9999',
            'date' => now()->toDateString(),
            'type' => TransactionType::Income->value,
            'finance_category_id' => $depositCategory->id,
            'cash_account_id' => $this->cash->id,
            'amount' => 25000,
            'description' => 'Deposit titipan uji saldo kas',
            'is_system' => true,
        ]);

        $this->assertSame(125000, $this->finance->accountBalance($this->cash));
        $this->assertSame(0, $this->finance->periodSummary(FinancePeriod::fromRequest([]))['income']);
    }

    public function test_only_owner_can_change_opening_balance_and_change_is_logged(): void
    {
        $service = app(CashAccountService::class);

        try {
            $service->update($this->cash, ['opening_balance' => 200000], auth()->user());
            $this->fail('Non-owner seharusnya tidak dapat mengubah saldo awal.');
        } catch (AuthorizationException) {
            // ok
        }

        $this->assertSame(100000, $this->cash->refresh()->opening_balance);

        $response = $this->actingAs($this->makeUserWithRole('keuangan'))->put(route('admin.finance.accounts.update', $this->cash), [
            'name' => $this->cash->name,
            'type' => $this->cash->type->value,
            'opening_balance' => 200000,
            'is_active' => 1,
        ]);
        $response->assertForbidden();
        $this->assertSame(100000, $this->cash->refresh()->opening_balance);

        $owner = $this->makeUserWithRole('owner');
        $this->actingAs($owner);
        $service->update($this->cash, ['opening_balance' => 200000], $owner);

        $this->assertSame(200000, $this->cash->refresh()->opening_balance);
        $this->assertSame(200000, $this->finance->accountBalance($this->cash));
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'cash_account.opening_balance_updated',
            'subject_type' => CashAccount::class,
            'subject_id' => $this->cash->id,
        ]);

        $log = ActivityLog::query()->where('action', 'cash_account.opening_balance_updated')->latest('id')->firstOrFail();
        $this->assertSame(100000, $log->old_values['opening_balance']);
        $this->assertSame(200000, $log->new_values['opening_balance']);
    }

    public function test_account_with_nonzero_balance_cannot_be_deactivated_or_deleted(): void
    {
        $service = app(CashAccountService::class);
        $this->makeManual('income', 10000, $this->cash->id, $this->incomeCategory->id);

        try {
            $service->deactivate($this->cash);
            $this->fail('Akun bersaldo tidak boleh dinonaktifkan.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('saldonya tidak nol', $exception->errors()['is_active'][0] ?? '');
        }

        $this->assertTrue($this->cash->refresh()->is_active);

        try {
            $service->delete($this->cash);
            $this->fail('Akun yang sudah dipakai transaksi tidak boleh dihapus.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Nonaktifkan', $exception->errors()['account'][0] ?? '');
        }

        // Akun tanpa saldo dan tanpa pemakaian boleh dinonaktifkan; tetap muncul di halaman akun.
        $emptyAccount = $this->makeCashAccount(['name' => 'Kas Kecil', 'opening_balance' => 0]);
        $service->deactivate($emptyAccount);
        $this->assertFalse($emptyAccount->refresh()->is_active);

        $this->get(route('admin.finance.accounts.index'))
            ->assertOk()
            ->assertSee('Kas Kecil')
            ->assertSee('Nonaktif');
    }

    public function test_account_number_is_masked_without_cashaccount_manage_permission(): void
    {
        $this->cash->update(['account_number' => '1234567890']);

        $viewer = User::factory()->create(['is_active' => true]);
        $viewer->givePermissionTo('transaction.view');

        $this->actingAs($viewer)->get(route('admin.finance.accounts.index'))
            ->assertOk()
            ->assertSee('******7890')
            ->assertDontSee('1234567890');

        $this->actingAs($viewer)->get(route('admin.finance.accounts.create'))->assertForbidden();

        $this->actingAs($this->makeUserWithRole('keuangan'))->get(route('admin.finance.accounts.index'))
            ->assertOk()
            ->assertSee('1234567890');
    }

    public function test_http_cash_account_and_category_crud_routes(): void
    {
        $store = $this->post(route('admin.finance.accounts.store'), [
            'name' => 'Kas HTTP Uji',
            'type' => 'cash',
            'opening_balance' => 0,
            'is_active' => 1,
        ]);
        $store->assertRedirect(route('admin.finance.accounts.index'));
        $account = CashAccount::query()->where('name', 'Kas HTTP Uji')->firstOrFail();
        $this->get(route('admin.finance.accounts.edit', $account))->assertOk();

        $this->put(route('admin.finance.accounts.update', $account), [
            'name' => 'Kas HTTP Uji Ubah',
            'type' => 'bank',
            'account_number' => '99887766',
            'opening_balance' => 0,
            'is_active' => 1,
        ])->assertRedirect(route('admin.finance.accounts.index'));
        $this->assertSame('Kas HTTP Uji Ubah', $account->refresh()->name);
        $this->assertSame('bank', $account->type->value);

        $this->delete(route('admin.finance.accounts.destroy', $account))->assertRedirect(route('admin.finance.accounts.index'));
        $this->assertDatabaseMissing('cash_accounts', ['id' => $account->id]);

        $this->post(route('admin.finance.categories.store'), [
            'name' => 'Kategori HTTP Uji',
            'type' => 'expense',
            'affects_profit' => 1,
            'is_active' => 1,
        ])->assertRedirect(route('admin.finance.categories.index'));
        $category = FinanceCategory::query()->where('name', 'Kategori HTTP Uji')->firstOrFail();
        $this->assertFalse($category->is_system);
        $this->assertTrue($category->allow_manual);

        $this->get(route('admin.finance.categories.edit', $category))->assertOk();
        $this->put(route('admin.finance.categories.update', $category), [
            'name' => 'Kategori HTTP Uji Ubah',
            'type' => 'expense',
            'affects_profit' => 1,
            'is_active' => 1,
        ])->assertRedirect(route('admin.finance.categories.index'));
        $this->assertSame('Kategori HTTP Uji Ubah', $category->refresh()->name);

        $this->delete(route('admin.finance.categories.destroy', $category))->assertRedirect(route('admin.finance.categories.index'));
        $this->assertDatabaseMissing('finance_categories', ['id' => $category->id]);
    }

    private function makeManual(string $type, int $amount, int $accountId, int $categoryId): Transaction
    {
        return $this->transactions->createManual([
            'type' => $type,
            'date' => now()->toDateString(),
            'amount' => $amount,
            'description' => 'Transaksi uji saldo akun '.$type.' '.$amount,
            'cash_account_id' => $accountId,
            'finance_category_id' => $categoryId,
        ], auth()->id());
    }
}
