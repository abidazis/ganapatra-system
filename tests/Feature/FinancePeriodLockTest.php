<?php

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Enums\RentalStatus;
use App\Models\CashAccount;
use App\Models\FinanceCategory;
use App\Models\Payment;
use App\Models\Rental;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\User;
use App\Services\DepositService;
use App\Services\FinanceService;
use App\Services\PaymentService;
use App\Services\RentalService;
use App\Services\TransactionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithCatalogData;
use Tests\TestCase;

class FinancePeriodLockTest extends TestCase
{
    use InteractsWithCatalogData;
    use RefreshDatabase;

    private TransactionService $transactions;

    private PaymentService $payments;

    private DepositService $deposits;

    private RentalService $rentals;

    private FinanceService $finance;

    private CashAccount $cash;

    private FinanceCategory $incomeCategory;

    private FinanceCategory $expenseCategory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();
        $this->seedFinanceMasterData();
        $this->actingAs($this->makeUserWithRole('owner'));

        $this->transactions = app(TransactionService::class);
        $this->payments = app(PaymentService::class);
        $this->deposits = app(DepositService::class);
        $this->rentals = app(RentalService::class);
        $this->finance = app(FinanceService::class);
        $this->cash = CashAccount::query()->where('name', 'Kas Tunai')->firstOrFail();
        $this->cash->update(['opening_balance' => 1000000]);
        $this->incomeCategory = FinanceCategory::query()->where('name', 'Lain-lain')->where('type', 'income')->firstOrFail();
        $this->expenseCategory = FinanceCategory::query()->where('name', 'Operasional')->where('type', 'expense')->firstOrFail();
    }

    public function test_locked_period_blocks_manual_create_edit_old_and_new_dates_and_void(): void
    {
        $old = $this->createManual('income', 50000, now()->subDays(10)->toDateString(), 'Transaksi lama sebelum periode dikunci');
        $boundary = $this->createManual('income', 50000, now()->subDays(5)->toDateString(), 'Transaksi batas periode dikunci');
        $open = $this->createManual('income', 50000, now()->toDateString(), 'Transaksi terbuka sesudah periode kunci');

        Setting::set('finance.locked_until', now()->subDays(5)->toDateString());

        // Tambah transaksi bertanggal <= locked_until ditolak.
        foreach ([now()->subDays(6)->toDateString(), now()->subDays(5)->toDateString()] as $date) {
            try {
                $this->createManual('income', 10000, $date, 'Transaksi baru dalam periode terkunci');
                $this->fail('Transaksi baru bertanggal terkunci seharusnya ditolak.');
            } catch (ValidationException $exception) {
                $this->assertStringContainsString('dikunci', $exception->errors()['date'][0] ?? '');
            }
        }

        // Transaksi bertanggal > locked_until tetap boleh.
        $newOpen = $this->createManual('income', 10000, now()->toDateString(), 'Transaksi baru di luar periode kunci');
        $this->assertNotNull($newOpen->id);

        // Edit yang memindahkan tanggal keluar dari periode terkunci tetap ditolak karena tanggal lama terkunci.
        try {
            $this->updateManual($old, now()->toDateString(), 'Memindahkan transaksi lama keluar periode kunci');
            $this->fail('Edit transaksi bertanggal lama terkunci seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('dikunci', $exception->errors()['date'][0] ?? '');
        }
        $this->assertSame(now()->subDays(10)->toDateString(), $old->refresh()->date->toDateString());

        // Edit transaksi terbuka yang memindahkan tanggal masuk ke periode terkunci ditolak karena tanggal baru terkunci.
        try {
            $this->updateManual($open, now()->subDays(6)->toDateString(), 'Memindahkan transaksi terbuka ke periode kunci');
            $this->fail('Edit ke tanggal terkunci seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('dikunci', $exception->errors()['date'][0] ?? '');
        }
        $this->assertSame(now()->toDateString(), $open->refresh()->date->toDateString());

        // Edit transaksi terbuka dengan tanggal tetap terbuka boleh.
        $updated = $this->transactions->updateManual($open, [
            'date' => now()->toDateString(),
            'type' => 'income',
            'amount' => 60000,
            'description' => 'Transaksi terbuka diubah nominalnya di luar kunci',
            'cash_account_id' => $open->cash_account_id,
            'finance_category_id' => $open->finance_category_id,
        ], auth()->id());
        $this->assertSame(60000, $updated->amount);

        // Void dicek terhadap tanggal asli transaksi, bukan hari ini.
        foreach ([$old, $boundary] as $lockedTransaction) {
            try {
                $this->transactions->voidManual($lockedTransaction, 'Coba void transaksi periode terkunci', auth()->id());
                $this->fail('Void transaksi bertanggal terkunci seharusnya ditolak.');
            } catch (ValidationException $exception) {
                $this->assertStringContainsString('dikunci', $exception->errors()['date'][0] ?? '');
            }
        }
        $this->assertNull($old->refresh()->voided_at);
        $this->assertNull($boundary->refresh()->voided_at);

        // Void transaksi terbuka boleh.
        $voided = $this->transactions->voidManual($open->refresh(), 'Void transaksi di luar periode kunci', auth()->id());
        $this->assertNotNull($voided->voided_at);
    }

    public function test_locked_period_blocks_payment_record_and_void_using_payment_date(): void
    {
        $rental = $this->makeBookedRental();
        $invoice = $rental->invoice()->firstOrFail();

        // Buat pembayaran sebelum periode dikunci, bertanggal lama.
        $oldPayment = $this->payments->record($invoice, [
            'amount' => 30000,
            'method' => 'cash',
            'paid_at' => now()->subDays(8)->format('Y-m-d H:i:s'),
            'cash_account_id' => $this->cash->id,
        ]);

        Setting::set('finance.locked_until', now()->subDays(5)->toDateString());

        // Pembayaran baru bertanggal terkunci ditolak.
        try {
            $this->payments->record($invoice, [
                'amount' => 10000,
                'method' => 'cash',
                'paid_at' => now()->subDays(6)->format('Y-m-d H:i:s'),
                'cash_account_id' => $this->cash->id,
            ]);
            $this->fail('Pembayaran bertanggal terkunci seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('dikunci', $exception->errors()['paid_at'][0] ?? '');
        }
        $this->assertSame(30000, $invoice->refresh()->paid);

        // Pembayaran baru bertanggal hari ini (di luar kunci) boleh.
        $newPayment = $this->payments->record($invoice, [
            'amount' => 10000,
            'method' => 'cash',
            'paid_at' => now()->format('Y-m-d H:i:s'),
            'cash_account_id' => $this->cash->id,
        ]);
        $this->assertNotNull($newPayment->id);

        // Void pembayaran lama ditolak karena paid_at aslinya dalam periode terkunci.
        try {
            $this->payments->void($oldPayment, 'Void pembayaran lama periode terkunci');
            $this->fail('Void pembayaran bertanggal terkunci seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('dikunci', $exception->errors()['payment'][0] ?? '');
        }
        $this->assertNull($oldPayment->refresh()->voided_at);
        $this->assertNull($oldPayment->receipt->refresh()->voided_at);
        $this->assertNull(Transaction::query()->where('reference_type', Payment::class)->where('reference_id', $oldPayment->id)->firstOrFail()->voided_at);

        // Void pembayaran baru (di luar kunci) boleh.
        $voided = $this->payments->void($newPayment, 'Koreksi pembayaran di luar periode kunci');
        $this->assertNotNull($voided->voided_at);
    }

    public function test_locked_period_blocks_rental_refund_using_refunded_at(): void
    {
        $rental = $this->makeBookedRental();
        $invoice = $rental->invoice()->firstOrFail();
        $this->payments->record($invoice, [
            'amount' => 50000,
            'method' => 'cash',
            'paid_at' => now()->subDays(8)->format('Y-m-d H:i:s'),
            'cash_account_id' => $this->cash->id,
        ]);

        Setting::set('finance.locked_until', now()->subDays(5)->toDateString());

        try {
            $this->rentals->cancelWithRefund($rental, [
                'cancel_reason' => 'Batal dengan refund bertanggal terkunci',
                'refund_amount' => 50000,
                'cash_account_id' => $this->cash->id,
                'method' => 'cash',
                'refunded_at' => now()->subDays(6)->format('Y-m-d H:i:s'),
            ]);
            $this->fail('Refund bertanggal terkunci seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('dikunci', $exception->errors()['refunded_at'][0] ?? '');
        }

        $this->assertSame(RentalStatus::Booked, $rental->refresh()->status);
        $this->assertSame(InvoiceStatus::Partial, $invoice->refresh()->status);
        $this->assertDatabaseCount('rental_refunds', 0);

        // Refund bertanggal hari ini (di luar kunci) berhasil.
        $cancelled = $this->rentals->cancelWithRefund($rental, [
            'cancel_reason' => 'Batal dengan refund di luar periode kunci',
            'refund_amount' => 50000,
            'cash_account_id' => $this->cash->id,
            'method' => 'cash',
            'refunded_at' => now()->format('Y-m-d H:i:s'),
        ]);
        $this->assertSame(RentalStatus::Cancelled, $cancelled->status);
        $this->assertSame(50000, $cancelled->refunded_amount);
    }

    public function test_locked_period_blocks_deposit_receive_refund_and_apply(): void
    {
        $rental = $this->makeBookedRental(deposit: 100000);
        $this->deposits->receive($rental, [
            'amount' => 100000,
            'cash_account_id' => $this->cash->id,
            'moved_at' => now()->subDays(8)->format('Y-m-d H:i:s'),
        ]);
        $returned = $this->rentals->pickUp($rental->refresh());
        $returned = $this->rentals->returnRental($returned, ['returned_at' => now()->format('Y-m-d H:i:s')]);

        $newRental = $this->makeBookedRental(deposit: 100000);

        Setting::set('finance.locked_until', now()->subDays(5)->toDateString());

        // Receive deposit bertanggal terkunci ditolak.
        try {
            $this->deposits->receive($newRental, [
                'amount' => 50000,
                'cash_account_id' => $this->cash->id,
                'moved_at' => now()->subDays(6)->format('Y-m-d H:i:s'),
            ]);
            $this->fail('Receive deposit bertanggal terkunci seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('dikunci', $exception->errors()['moved_at'][0] ?? '');
        }
        $this->assertDatabaseCount('deposit_movements', 1);

        // Receive hari ini (di luar kunci) boleh.
        $received = $this->deposits->receive($newRental, [
            'amount' => 50000,
            'cash_account_id' => $this->cash->id,
            'moved_at' => now()->format('Y-m-d H:i:s'),
        ]);
        $this->assertNotNull($received->id);

        // Refund deposit bertanggal terkunci ditolak.
        try {
            $this->deposits->refund($returned, [
                'amount' => 30000,
                'cash_account_id' => $this->cash->id,
                'moved_at' => now()->subDays(6)->format('Y-m-d H:i:s'),
            ]);
            $this->fail('Refund deposit bertanggal terkunci seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('dikunci', $exception->errors()['moved_at'][0] ?? '');
        }

        // Apply deposit bertanggal terkunci ditolak.
        try {
            $this->deposits->apply($returned, [
                'amount' => 20000,
                'cash_account_id' => $this->cash->id,
                'moved_at' => now()->subDays(6)->format('Y-m-d H:i:s'),
            ]);
            $this->fail('Apply deposit bertanggal terkunci seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('dikunci', $exception->errors()['moved_at'][0] ?? '');
        }

        // Refund & apply hari ini boleh.
        $refunded = $this->deposits->refund($returned, [
            'amount' => 30000,
            'cash_account_id' => $this->cash->id,
            'moved_at' => now()->format('Y-m-d H:i:s'),
        ]);
        $this->assertNotNull($refunded->id);

        $applied = $this->deposits->apply($returned, [
            'amount' => 20000,
            'cash_account_id' => $this->cash->id,
            'moved_at' => now()->format('Y-m-d H:i:s'),
        ]);
        $this->assertNotNull($applied->id);
    }

    public function test_finance_settings_can_only_be_managed_by_owner(): void
    {
        foreach (['keuangan', 'admin_operasional', 'staf_gudang', 'pengurus'] as $role) {
            $this->actingAs($this->makeUserWithRole($role))
                ->get(route('admin.finance.settings.edit'))
                ->assertForbidden();
        }

        $withPermissionOnly = User::factory()->create(['is_active' => true]);
        $withPermissionOnly->givePermissionTo('settings.manage');
        $this->actingAs($withPermissionOnly)->get(route('admin.finance.settings.edit'))->assertForbidden();
        $this->actingAs($withPermissionOnly)->put(route('admin.finance.settings.update'), [
            'locked_until' => now()->toDateString(),
            'allow_negative_balance' => 1,
            'require_proof_expense' => 1,
        ])->assertForbidden();

        $owner = $this->makeUserWithRole('owner');
        $this->actingAs($owner)->get(route('admin.finance.settings.edit'))->assertOk();

        $this->actingAs($owner)->put(route('admin.finance.settings.update'), [
            'locked_until' => '2026-12-31',
            'allow_negative_balance' => 1,
            'require_proof_expense' => 1,
        ])->assertRedirect(route('admin.finance.settings.edit'));

        $this->assertSame('2026-12-31', Setting::get('finance.locked_until'));
        $this->assertTrue((bool) Setting::get('finance.allow_negative_balance'));
        $this->assertTrue((bool) Setting::get('finance.require_proof_expense'));

        $this->actingAs($owner)->put(route('admin.finance.settings.update'), [
            'locked_until' => '',
            'allow_negative_balance' => 0,
            'require_proof_expense' => 0,
        ]);
        $this->assertNull(Setting::get('finance.locked_until'));
        $this->assertFalse((bool) Setting::get('finance.allow_negative_balance'));
    }

    private function createManual(string $type, int $amount, string $date, string $description): Transaction
    {
        return $this->transactions->createManual([
            'type' => $type,
            'date' => $date,
            'amount' => $amount,
            'description' => $description,
            'cash_account_id' => $this->cash->id,
            'finance_category_id' => $type === 'income' ? $this->incomeCategory->id : $this->expenseCategory->id,
        ], auth()->id());
    }

    private function updateManual(Transaction $transaction, string $newDate, string $description): Transaction
    {
        return $this->transactions->updateManual($transaction, [
            'date' => $newDate,
            'type' => $transaction->type->value,
            'amount' => $transaction->amount,
            'description' => $description.' diubah',
            'cash_account_id' => $transaction->cash_account_id,
            'finance_category_id' => $transaction->finance_category_id,
        ], auth()->id());
    }

    private function makeBookedRental(int $deposit = 0): Rental
    {
        $product = $this->makeProduct(['price_per_day' => 100000, 'deposit' => $deposit]);
        $variant = $this->makeVariant($product, ['stock_total' => 20]);
        $customer = $this->makeCustomer();
        $today = CarbonImmutable::today();

        $rental = $this->rentals->create([
            'customer_id' => $customer->id,
            'event_start_date' => $today->subDays(10)->toDateString(),
            'event_end_date' => $today->subDays(10)->toDateString(),
            'start_date' => $today->subDays(14)->toDateString(),
            'end_date' => $today->subDays(8)->toDateString(),
            'items' => [[
                'product_variant_id' => $variant->id,
                'qty' => 1,
                'price_per_day' => 100000,
            ]],
            'discount' => 0,
        ]);

        return $this->rentals->book($rental);
    }
}
