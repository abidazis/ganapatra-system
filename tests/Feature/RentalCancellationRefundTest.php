<?php

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Enums\RentalStatus;
use App\Models\CashAccount;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Rental;
use App\Models\RentalRefund;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\TransactionAttachment;
use App\Services\DepositService;
use App\Services\FinancePeriod;
use App\Services\FinanceService;
use App\Services\PaymentService;
use App\Services\RentalService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithCatalogData;
use Tests\TestCase;

class RentalCancellationRefundTest extends TestCase
{
    use InteractsWithCatalogData;
    use RefreshDatabase;

    private RentalService $rentals;

    private PaymentService $payments;

    private DepositService $deposits;

    private FinanceService $finance;

    private CashAccount $cash;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();
        $this->seedFinanceMasterData();
        $this->actingAs($this->makeUserWithRole('owner'));

        $this->rentals = app(RentalService::class);
        $this->payments = app(PaymentService::class);
        $this->deposits = app(DepositService::class);
        $this->finance = app(FinanceService::class);
        $this->cash = CashAccount::query()->where('name', 'Kas Tunai')->firstOrFail();
    }

    public function test_full_refund_cancels_rental_voids_invoice_keeps_payment_and_creates_expense(): void
    {
        $rental = $this->makeBookedRental();
        $invoice = $rental->invoice()->firstOrFail();
        $payment = $this->pay($invoice, 100000);

        $cancelled = $this->rentals->cancelWithRefund($rental, [
            'cancel_reason' => 'Acara dibatalkan pelanggan',
            'refund_amount' => 100000,
            'cash_account_id' => $this->cash->id,
            'method' => 'transfer',
            'refunded_at' => now()->subMinute()->format('Y-m-d H:i:s'),
            'note' => 'Refund penuh',
        ]);

        $this->assertSame(RentalStatus::Cancelled, $cancelled->status);
        $this->assertSame(100000, $cancelled->refunded_amount);
        $this->assertSame(0, $cancelled->forfeited_amount);
        $this->assertNotNull($cancelled->cancelled_at);
        $this->assertSame('Acara dibatalkan pelanggan', $cancelled->cancel_reason);

        $refund = RentalRefund::query()->firstOrFail();
        $this->assertSame($cancelled->id, $refund->rental_id);
        $this->assertSame($invoice->id, $refund->invoice_id);
        $this->assertSame(100000, $refund->amount);
        $this->assertSame('transfer', $refund->method);
        $this->assertSame($this->cash->id, $refund->cash_account_id);
        $this->assertSame('Refund penuh', $refund->note);
        $this->assertNotNull($refund->transaction_id);
        $this->assertNull($refund->voided_at);

        $expense = Transaction::query()->findOrFail($refund->transaction_id);
        $this->assertSame('expense', $expense->type->value);
        $this->assertTrue($expense->is_system);
        $this->assertSame('Pengembalian Pembayaran Sewa', $expense->financeCategory->name);
        $this->assertTrue($expense->financeCategory->affects_profit);
        $this->assertFalse($expense->financeCategory->allow_manual);
        $this->assertSame(100000, $expense->amount);
        $this->assertSame(RentalRefund::class, $expense->reference_type);
        $this->assertSame($refund->id, $expense->reference_id);
        $this->assertSame($this->cash->id, $expense->cash_account_id);
        $this->assertStringContainsString($cancelled->code, (string) $expense->description);
        $this->assertStringContainsString('Pelanggan Uji', (string) $expense->description);

        // Invoice void, pembayaran lama TIDAK di-void.
        $this->assertSame(InvoiceStatus::Void, $invoice->refresh()->status);
        $this->assertNull($payment->refresh()->voided_at);
        $this->assertNull($payment->receipt->refresh()->voided_at);
        $this->assertNull($payment->transaction->refresh()->voided_at);
        $this->assertSame(100000, (int) Payment::query()->notVoided()->sum('amount'));

        // Saldo kas: 100.000 masuk − 100.000 refund = 0; laba: 100.000 − 100.000 = 0.
        $this->assertSame(0, $this->finance->accountBalance($this->cash));
        $summary = $this->finance->periodSummary(FinancePeriod::fromRequest([]));
        $this->assertSame(100000, $summary['income']);
        $this->assertSame(100000, $summary['expense']);
        $this->assertSame(0, $summary['net']);

        $this->assertDatabaseHas('activity_logs', ['action' => 'rental.cancelled', 'subject_id' => $cancelled->id]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'rental.refund_created', 'subject_id' => $refund->id]);
    }

    public function test_partial_refund_records_forfeited_dp_and_profit(): void
    {
        $rental = $this->makeBookedRental();
        $invoice = $rental->invoice()->firstOrFail();
        $payment = $this->pay($invoice, 80000);

        $cancelled = $this->rentals->cancelWithRefund($rental, [
            'cancel_reason' => 'Batal sebagian, DP hangus',
            'refund_amount' => 30000,
            'cash_account_id' => $this->cash->id,
            'method' => 'cash',
            'refunded_at' => now()->subMinute()->format('Y-m-d H:i:s'),
        ]);

        $this->assertSame(RentalStatus::Cancelled, $cancelled->status);
        $this->assertSame(30000, $cancelled->refunded_amount);
        $this->assertSame(50000, $cancelled->forfeited_amount);
        $this->assertSame(InvoiceStatus::Void, $invoice->refresh()->status);
        $this->assertNull($payment->refresh()->voided_at);

        $refund = RentalRefund::query()->firstOrFail();
        $this->assertSame(30000, $refund->amount);
        $this->assertSame(30000, Transaction::query()->findOrFail($refund->transaction_id)->amount);

        // Saldo: 80.000 − 30.000 = 50.000; laba: 80.000 − 30.000 = 50.000 (DP hangus tetap pendapatan).
        $this->assertSame(50000, $this->finance->accountBalance($this->cash));
        $summary = $this->finance->periodSummary(FinancePeriod::fromRequest([]));
        $this->assertSame(80000, $summary['income']);
        $this->assertSame(30000, $summary['expense']);
        $this->assertSame(50000, $summary['net']);
    }

    public function test_zero_refund_forfeits_all_payments_without_refund_record_or_expense(): void
    {
        $rental = $this->makeBookedRental();
        $invoice = $rental->invoice()->firstOrFail();
        $payment = $this->pay($invoice, 100000);

        $cancelled = $this->rentals->cancelWithRefund($rental, [
            'cancel_reason' => 'Pelanggan membatalkan sepihak',
            'refund_amount' => 0,
        ]);

        $this->assertSame(RentalStatus::Cancelled, $cancelled->status);
        $this->assertSame(0, $cancelled->refunded_amount);
        $this->assertSame(100000, $cancelled->forfeited_amount);
        $this->assertDatabaseCount('rental_refunds', 0);

        $this->assertSame(0, Transaction::query()->whereHas('financeCategory', fn ($q) => $q->where('name', 'Pengembalian Pembayaran Sewa'))->count());
        $this->assertSame(InvoiceStatus::Void, $invoice->refresh()->status);
        $this->assertNull($payment->refresh()->voided_at);
        $this->assertSame(100000, $this->finance->accountBalance($this->cash));

        $summary = $this->finance->periodSummary(FinancePeriod::fromRequest([]));
        $this->assertSame(100000, $summary['income']);
        $this->assertSame(0, $summary['expense']);
        $this->assertSame(100000, $summary['net']);
    }

    public function test_cancellation_with_active_payment_requires_both_permissions_and_validates_refund(): void
    {
        $rental = $this->makeBookedRental();
        $invoice = $rental->invoice()->firstOrFail();
        $this->pay($invoice, 50000);

        foreach (['admin_operasional', 'keuangan', 'staf_gudang'] as $role) {
            $this->actingAs($this->makeUserWithRole($role));

            try {
                $this->rentals->cancelWithRefund($rental, [
                    'cancel_reason' => 'Coba batal tanpa hak lengkap',
                    'refund_amount' => 0,
                ]);
                $this->fail("Role {$role} seharusnya tidak dapat membatalkan sewa berpembayaran.");
            } catch (AuthorizationException) {
                // ok
            }
        }

        $this->assertSame(RentalStatus::Booked, $rental->refresh()->status);
        $this->assertSame(InvoiceStatus::Partial, $invoice->refresh()->status);

        // HTTP: admin operasional ditolak 403.
        $admin = $this->makeUserWithRole('admin_operasional');
        $this->actingAs($admin)->post(route('admin.rentals.cancel', $rental), [
            'cancel_reason' => 'Coba batal via HTTP',
            'refund_amount' => 0,
        ])->assertForbidden();

        $this->actingAs($this->makeUserWithRole('owner'));

        // Refund melebihi pembayaran aktif ditolak.
        try {
            $this->rentals->cancelWithRefund($rental, [
                'cancel_reason' => 'Refund melebihi pembayaran aktif',
                'refund_amount' => 60000,
                'cash_account_id' => $this->cash->id,
                'method' => 'cash',
                'refunded_at' => now()->subMinute()->format('Y-m-d H:i:s'),
            ]);
            $this->fail('Refund melebihi total dibayar seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('refund_amount', $exception->errors());
        }
        $this->assertSame(RentalStatus::Booked, $rental->refresh()->status);
        $this->assertSame(InvoiceStatus::Partial, $invoice->refresh()->status);

        // Tanggal refund di masa depan ditolak.
        try {
            $this->rentals->cancelWithRefund($rental, [
                'cancel_reason' => 'Refund tanggal masa depan',
                'refund_amount' => 10000,
                'cash_account_id' => $this->cash->id,
                'method' => 'cash',
                'refunded_at' => now()->addDay()->format('Y-m-d H:i:s'),
            ]);
            $this->fail('Refund di masa depan seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('refunded_at', $exception->errors());
        }

        // Metode deposit ditolak untuk refund.
        try {
            $this->rentals->cancelWithRefund($rental, [
                'cancel_reason' => 'Refund metode deposit tidak sah',
                'refund_amount' => 10000,
                'cash_account_id' => $this->cash->id,
                'method' => 'deposit',
                'refunded_at' => now()->subMinute()->format('Y-m-d H:i:s'),
            ]);
            $this->fail('Metode deposit seharusnya ditolak untuk refund.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('method', $exception->errors());
        }
    }

    public function test_deposit_still_held_blocks_cancellation_with_payment(): void
    {
        $rental = $this->makeBookedRental(deposit: 100000);
        $invoice = $rental->invoice()->firstOrFail();
        $this->pay($invoice, 50000);
        $this->deposits->receive($rental, [
            'amount' => 50000,
            'cash_account_id' => $this->cash->id,
            'moved_at' => now()->subMinute()->format('Y-m-d H:i:s'),
        ]);

        try {
            $this->rentals->cancelWithRefund($rental, [
                'cancel_reason' => 'Batal padahal deposit masih ditahan',
                'refund_amount' => 50000,
                'cash_account_id' => $this->cash->id,
                'method' => 'cash',
                'refunded_at' => now()->subMinute()->format('Y-m-d H:i:s'),
            ]);
            $this->fail('Deposit ditahan seharusnya memblokir pembatalan.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('kembalikan deposit terlebih dahulu', strtolower($exception->errors()['status'][0] ?? ''));
        }

        $this->assertSame(RentalStatus::Booked, $rental->refresh()->status);
        $this->assertSame(InvoiceStatus::Partial, $invoice->refresh()->status);
        $this->assertDatabaseCount('rental_refunds', 0);
    }

    public function test_refund_negative_balance_is_rejected_unless_allowed_and_account_is_locked(): void
    {
        $rental = $this->makeBookedRental();
        $invoice = $rental->invoice()->firstOrFail();
        $this->pay($invoice, 100000);

        $emptyAccount = $this->makeCashAccount(['name' => 'Akun Kosong Refund', 'opening_balance' => 0]);

        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            $this->rentals->cancelWithRefund($rental, [
                'cancel_reason' => 'Refund dari akun yang saldonya kurang',
                'refund_amount' => 50000,
                'cash_account_id' => $emptyAccount->id,
                'method' => 'cash',
                'refunded_at' => now()->subMinute()->format('Y-m-d H:i:s'),
            ]);
            $this->fail('Refund yang membuat saldo akun negatif seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('tidak mencukupi', $exception->errors()['refund_amount'][0] ?? '');
        }

        $queries = collect(DB::getQueryLog())->pluck('query')->map(fn ($sql): string => strtolower((string) $sql));
        $this->assertTrue($queries->contains(fn (string $sql): bool => str_contains($sql, 'cash_accounts') && str_contains($sql, 'for update')));

        $this->assertSame(RentalStatus::Booked, $rental->refresh()->status);
        $this->assertSame(0, $this->finance->accountBalance($emptyAccount));

        Setting::set('finance.allow_negative_balance', 1);

        $cancelled = $this->rentals->cancelWithRefund($rental, [
            'cancel_reason' => 'Refund diizinkan meski saldo negatif',
            'refund_amount' => 50000,
            'cash_account_id' => $emptyAccount->id,
            'method' => 'cash',
            'refunded_at' => now()->subMinute()->format('Y-m-d H:i:s'),
        ]);

        $this->assertSame(RentalStatus::Cancelled, $cancelled->status);
        $this->assertSame(-50000, $this->finance->accountBalance($emptyAccount));
    }

    public function test_refund_proof_is_private_and_linked_to_expense_transaction_attachment(): void
    {
        Storage::fake('private');
        Storage::fake('public_uploads');

        $rental = $this->makeBookedRental();
        $invoice = $rental->invoice()->firstOrFail();
        $this->pay($invoice, 100000);

        $this->rentals->cancelWithRefund($rental, [
            'cancel_reason' => 'Batal dengan bukti transfer refund',
            'refund_amount' => 40000,
            'cash_account_id' => $this->cash->id,
            'method' => 'transfer',
            'refunded_at' => now()->subMinute()->format('Y-m-d H:i:s'),
            'proof' => UploadedFile::fake()->image('bukti-refund.jpg', 30, 30),
        ]);

        $refund = RentalRefund::query()->firstOrFail();
        $this->assertNotNull($refund->proof_path);
        Storage::disk('private')->assertExists($refund->proof_path);
        Storage::disk('public_uploads')->assertMissing($refund->proof_path);
        $this->assertCount(1, Storage::disk('private')->allFiles('rental_refunds/proofs'));

        $transaction = Transaction::query()->findOrFail($refund->transaction_id);
        $attachment = $transaction->attachments()->firstOrFail();
        $this->assertSame($refund->proof_path, $attachment->path);
        $this->assertCount(0, Storage::disk('private')->allFiles('transactions/'.$transaction->id));
        $this->assertSame(1, TransactionAttachment::query()->count());

        // Bukti dapat diakses via controller berizin.
        $this->actingAs($this->makeUserWithRole('keuangan'))
            ->get(route('admin.finance.attachments.show', $attachment))
            ->assertOk();

        $this->actingAs($this->makeUserWithRole('pengurus'))
            ->get(route('admin.finance.attachments.show', $attachment))
            ->assertForbidden();
    }

    private function makeBookedRental(int $deposit = 0): Rental
    {
        $product = $this->makeProduct(['price_per_day' => 100000, 'deposit' => $deposit]);
        $variant = $this->makeVariant($product, ['stock_total' => 20]);
        $customer = $this->makeCustomer();
        $today = CarbonImmutable::today();

        $rental = $this->rentals->create([
            'customer_id' => $customer->id,
            'event_start_date' => $today->addDays(10)->toDateString(),
            'event_end_date' => $today->addDays(10)->toDateString(),
            'start_date' => $today->addDays(6)->toDateString(),
            'end_date' => $today->addDays(12)->toDateString(),
            'items' => [[
                'product_variant_id' => $variant->id,
                'qty' => 1,
                'price_per_day' => 100000,
            ]],
            'discount' => 0,
        ]);

        return $this->rentals->book($rental);
    }

    private function pay(Invoice $invoice, int $amount): Payment
    {
        return $this->payments->record($invoice, [
            'amount' => $amount,
            'method' => 'cash',
            'paid_at' => now()->subMinute()->format('Y-m-d H:i:s'),
            'cash_account_id' => $this->cash->id,
        ]);
    }
}
