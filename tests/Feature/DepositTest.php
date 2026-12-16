<?php

namespace Tests\Feature;

use App\Enums\DepositMovementType;
use App\Enums\InvoiceStatus;
use App\Enums\RentalStatus;
use App\Models\ActivityLog;
use App\Models\CashAccount;
use App\Models\DepositMovement;
use App\Models\Payment;
use App\Models\Rental;
use App\Models\Transaction;
use App\Services\DepositService;
use App\Services\FinanceService;
use App\Services\PaymentService;
use App\Services\RentalService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithCatalogData;
use Tests\TestCase;

class DepositTest extends TestCase
{
    use InteractsWithCatalogData;
    use RefreshDatabase;

    private RentalService $rentals;

    private DepositService $deposits;

    private PaymentService $payments;

    private FinanceService $finance;

    private CashAccount $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();
        $this->seedFinanceMasterData();
        $this->actingAs($this->makeUserWithRole('keuangan'));

        $this->rentals = app(RentalService::class);
        $this->deposits = app(DepositService::class);
        $this->payments = app(PaymentService::class);
        $this->finance = app(FinanceService::class);
        $this->account = CashAccount::query()->where('name', 'Kas Tunai')->firstOrFail();
    }

    public function test_receive_and_refund_deposit_affect_cash_but_not_profit(): void
    {
        $rental = $this->bookedRental();

        $received = $this->deposits->receive($rental, [
            'amount' => 60000,
            'cash_account_id' => $this->account->id,
            'moved_at' => now()->subMinute()->format('Y-m-d H:i:s'),
            'note' => 'Terima deposit awal',
        ]);

        $this->assertSame(DepositMovementType::Received, $received->type);
        $this->assertSame(60000, $received->amount);
        $this->assertSame(60000, $this->deposits->heldBalance($rental));
        $this->assertSame(60000, $this->finance->accountBalance($this->account));
        $this->assertSame(0, $this->finance->newMoneyIn());

        $income = Transaction::query()->findOrFail($received->transaction_id);
        $this->assertSame('income', $income->type->value);
        $this->assertSame('Deposit Diterima (Titipan)', $income->financeCategory->name);
        $this->assertFalse($income->financeCategory->affects_profit);
        $this->assertTrue($income->is_system);
        $this->assertSame(DepositMovement::class, $income->reference_type);
        $this->assertSame($received->id, $income->reference_id);
        $this->assertSame($this->account->id, $income->cash_account_id);
        $this->assertSame(60000, $income->amount);

        // Total diterima tidak boleh melebihi deposit sewa (100.000).
        try {
            $this->deposits->receive($rental, [
                'amount' => 50000,
                'cash_account_id' => $this->account->id,
                'moved_at' => now()->subMinute()->format('Y-m-d H:i:s'),
            ]);
            $this->fail('Deposit melebihi deposit sewa seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('melebihi deposit sewa', $exception->errors()['amount'][0] ?? '');
        }

        $this->deposits->receive($rental, [
            'amount' => 40000,
            'cash_account_id' => $this->account->id,
            'moved_at' => now()->subMinute()->format('Y-m-d H:i:s'),
        ]);
        $this->assertSame(100000, $this->deposits->heldBalance($rental));
        $this->assertSame(100000, $this->finance->accountBalance($this->account));

        // Refund saat sewa masih dipesan diperbolehkan (aturan status baru).
        $this->deposits->refund($rental, [
            'amount' => 10000,
            'cash_account_id' => $this->account->id,
            'moved_at' => now()->subMinute()->format('Y-m-d H:i:s'),
        ]);
        $this->assertSame(90000, $this->deposits->heldBalance($rental));
        $this->assertSame(90000, $this->finance->accountBalance($this->account));

        // Refund saat picked_up ditolak.
        $pickedUp = $this->rentals->pickUp($rental->refresh());
        try {
            $this->deposits->refund($pickedUp, [
                'amount' => 10000,
                'cash_account_id' => $this->account->id,
                'moved_at' => now()->subMinute()->format('Y-m-d H:i:s'),
            ]);
            $this->fail('Refund saat picked_up seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
            $this->assertStringContainsString('dipesan, dikembalikan, atau selesai', $exception->errors()['status'][0]);
        }

        $rental = $this->rentals->returnRental($pickedUp, [
            'returned_at' => now()->format('Y-m-d H:i:s'),
        ]);
        $this->assertSame(RentalStatus::Returned, $rental->status);

        $refunded = $this->deposits->refund($rental, [
            'amount' => 70000,
            'cash_account_id' => $this->account->id,
            'moved_at' => now()->subMinute()->format('Y-m-d H:i:s'),
            'note' => 'Refund sebagian',
        ]);

        $this->assertSame(DepositMovementType::Refunded, $refunded->type);
        $this->assertSame(20000, $this->deposits->heldBalance($rental));
        $this->assertSame(20000, $this->finance->accountBalance($this->account));
        $this->assertSame(0, $this->finance->newMoneyIn());

        $expense = Transaction::query()->findOrFail($refunded->transaction_id);
        $this->assertSame('expense', $expense->type->value);
        $this->assertSame('Deposit Dikembalikan/Dipakai', $expense->financeCategory->name);
        $this->assertFalse($expense->financeCategory->affects_profit);
        $this->assertSame(70000, $expense->amount);

        try {
            $this->deposits->refund($rental, [
                'amount' => 40000,
                'cash_account_id' => $this->account->id,
                'moved_at' => now()->subMinute()->format('Y-m-d H:i:s'),
            ]);
            $this->fail('Refund melebihi saldo ditahan seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('melebihi saldo deposit', $exception->errors()['amount'][0] ?? '');
        }

        $this->deposits->refund($rental, [
            'amount' => 20000,
            'cash_account_id' => $this->account->id,
            'moved_at' => now()->subMinute()->format('Y-m-d H:i:s'),
        ]);
        $this->assertSame(0, $this->deposits->heldBalance($rental));
        $this->assertSame(0, $this->finance->accountBalance($this->account));
        $this->assertSame(2, ActivityLog::query()->where('action', 'deposit.received')->count());
        $this->assertSame(3, ActivityLog::query()->where('action', 'deposit.refunded')->count());
    }

    public function test_apply_deposit_to_invoice_keeps_cash_balance_but_records_revenue_and_reduces_held(): void
    {
        $rental = $this->bookedRental();
        $invoice = $rental->invoice()->firstOrFail();
        $this->assertSame(50000, $invoice->total);

        $this->deposits->receive($rental, [
            'amount' => 100000,
            'cash_account_id' => $this->account->id,
            'moved_at' => now()->subMinute()->format('Y-m-d H:i:s'),
        ]);

        $rental = $this->returnRental($rental->refresh());

        $movement = $this->deposits->apply($rental, [
            'amount' => 30000,
            'cash_account_id' => $this->account->id,
            'moved_at' => now()->subMinute()->format('Y-m-d H:i:s'),
            'note' => 'Pakai deposit untuk tagihan',
        ]);

        $this->assertSame(DepositMovementType::Applied, $movement->type);
        $this->assertNotNull($movement->payment_id);
        $this->assertNotNull($movement->transaction_id);
        $this->assertSame(70000, $this->deposits->heldBalance($rental));

        $invoice->refresh();
        $this->assertSame(30000, $invoice->paid);
        $this->assertSame(InvoiceStatus::Partial, $invoice->status);
        $this->assertSame(30000, $rental->refresh()->paid_total);

        $payment = Payment::query()->findOrFail($movement->payment_id);
        $this->assertSame('deposit', $payment->method->value);
        $this->assertSame(30000, $payment->amount);
        $this->assertNotNull($payment->receipt);
        $this->assertSame(30000, (int) Payment::query()->notVoided()->sum('amount'));

        $paymentIncome = $payment->transaction;
        $this->assertNotNull($paymentIncome);
        $this->assertSame('income', $paymentIncome->type->value);
        $this->assertSame('Pendapatan Sewa', $paymentIncome->financeCategory->name);
        $this->assertTrue($paymentIncome->financeCategory->affects_profit);
        $this->assertTrue($paymentIncome->is_system);
        $this->assertSame(30000, $paymentIncome->amount);

        $expense = Transaction::query()->findOrFail($movement->transaction_id);
        $this->assertSame('expense', $expense->type->value);
        $this->assertSame('Deposit Dikembalikan/Dipakai', $expense->financeCategory->name);
        $this->assertFalse($expense->financeCategory->affects_profit);
        $this->assertSame(30000, $expense->amount);
        $this->assertSame($this->account->id, $expense->cash_account_id);

        // Saldo kas tidak berubah (income 30.000 dan expense 30.000 saling meniadakan).
        $this->assertSame(100000, $this->finance->accountBalance($this->account));
        // Uang masuk baru tidak menghitung pembayaran bermetode deposit maupun titipan.
        $this->assertSame(0, $this->finance->newMoneyIn());

        try {
            $this->deposits->apply($rental, [
                'amount' => 80000,
                'cash_account_id' => $this->account->id,
                'moved_at' => now()->subMinute()->format('Y-m-d H:i:s'),
            ]);
            $this->fail('Pemakaian melebihi saldo deposit seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('melebihi saldo deposit', $exception->errors()['amount'][0] ?? '');
        }

        try {
            $this->deposits->apply($rental, [
                'amount' => 30000,
                'cash_account_id' => $this->account->id,
                'moved_at' => now()->subMinute()->format('Y-m-d H:i:s'),
            ]);
            $this->fail('Pemakaian melebihi sisa tagihan seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('melebihi sisa tagihan', $exception->errors()['amount'][0] ?? '');
        }

        $this->deposits->apply($rental, [
            'amount' => 20000,
            'cash_account_id' => $this->account->id,
            'moved_at' => now()->subMinute()->format('Y-m-d H:i:s'),
        ]);

        $invoice->refresh();
        $this->assertSame(50000, $invoice->paid);
        $this->assertSame(InvoiceStatus::Paid, $invoice->status);
        $this->assertSame(0, $this->finance->newMoneyIn());
        $this->assertSame(100000, $this->finance->accountBalance($this->account));
        $this->assertSame(2, ActivityLog::query()->where('action', 'deposit.applied')->count());

        // PDF invoice tetap dapat dihasilkan.
        $this->get(route('admin.invoices.pdf', $invoice))->assertOk();
    }

    public function test_voiding_deposit_payment_voids_movement_and_expense_and_restores_balances(): void
    {
        $rental = $this->bookedRental();
        $invoice = $rental->invoice()->firstOrFail();
        $this->deposits->receive($rental, [
            'amount' => 100000,
            'cash_account_id' => $this->account->id,
            'moved_at' => now()->subMinute()->format('Y-m-d H:i:s'),
        ]);

        $rental = $this->returnRental($rental->refresh());

        $movement = $this->deposits->apply($rental, [
            'amount' => 30000,
            'cash_account_id' => $this->account->id,
            'moved_at' => now()->subMinute()->format('Y-m-d H:i:s'),
        ]);
        $payment = Payment::query()->findOrFail($movement->payment_id);
        $expenseId = $movement->transaction_id;

        $this->assertSame(70000, $this->deposits->heldBalance($rental));
        $this->assertSame(100000, $this->finance->accountBalance($this->account));

        $this->payments->void($payment, 'Salah pakai deposit');

        $payment->refresh();
        $this->assertNotNull($payment->voided_at);
        $this->assertNotNull($payment->receipt->refresh()->voided_at);
        $this->assertNotNull($payment->transaction->refresh()->voided_at);

        $movement->refresh();
        $this->assertNotNull($movement->voided_at);
        $this->assertSame('Salah pakai deposit', $movement->void_reason);
        $this->assertNotNull(Transaction::query()->findOrFail($expenseId)->voided_at);

        // Saldo deposit kembali, invoice kembali belum bayar, saldo kas tetap konsisten.
        $this->assertSame(100000, $this->deposits->heldBalance($rental));
        $invoice->refresh();
        $this->assertSame(0, $invoice->paid);
        $this->assertSame(InvoiceStatus::Unpaid, $invoice->status);
        $this->assertSame(0, $rental->refresh()->paid_total);
        $this->assertSame(100000, $this->finance->accountBalance($this->account));
        $this->assertSame(0, $this->finance->newMoneyIn());
        $this->assertSame(0, Transaction::query()->notVoided()->where('type', 'expense')->count());
        $this->assertSame(1, Transaction::query()->notVoided()->where('type', 'income')->count());
        $this->assertSame(1, ActivityLog::query()->where('action', 'payment.voided')->count());

        // Kwitansi void tetap PDF valid.
        $this->get(route('admin.payments.receipt', $payment))->assertOk();
    }

    public function test_deposit_payment_without_movement_cannot_be_voided_alone(): void
    {
        $rental = $this->bookedRental();
        $invoice = $rental->invoice()->firstOrFail();

        $payment = $this->payments->record($invoice, [
            'amount' => 10000,
            'method' => 'deposit',
            'paid_at' => now()->subMinute()->format('Y-m-d H:i:s'),
            'cash_account_id' => $this->account->id,
        ]);

        try {
            $this->payments->void($payment, 'Coba void sendiri');
            $this->fail('Pembayaran deposit tanpa data pemakaian seharusnya tidak dapat di-void.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('tidak dapat di-void sendirian', $exception->errors()['payment'][0] ?? '');
        }

        $this->assertNull($payment->refresh()->voided_at);
        $this->assertSame(10000, $invoice->refresh()->paid);
    }

    public function test_complete_and_cancel_warn_or_block_when_deposit_is_still_held(): void
    {
        $owner = $this->makeUserWithRole('owner');

        $rental = $this->bookedRental();
        $this->deposits->receive($rental, [
            'amount' => 50000,
            'cash_account_id' => $this->account->id,
            'moved_at' => now()->subMinute()->format('Y-m-d H:i:s'),
        ]);

        try {
            $this->rentals->cancel($rental, 'Batal');
            $this->fail('Pembatalan dengan deposit ditahan seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('kembalikan deposit terlebih dahulu', strtolower($exception->errors()['status'][0] ?? ''));
        }

        $returned = $this->returnRental($rental->refresh());
        $this->assertSame(RentalStatus::Returned, $returned->status);

        $response = $this->actingAs($owner)->post(route('admin.rentals.complete', $returned));
        $response->assertRedirect(route('admin.rentals.show', $returned));
        $response->assertSessionHas('warning', fn ($message): bool => str_contains((string) $message, 'Deposit belum dikembalikan'));
        $this->assertSame(RentalStatus::Completed, $returned->refresh()->status);

        $this->actingAs($owner)->get(route('admin.rentals.show', $returned))
            ->assertOk()
            ->assertSee('Deposit belum dikembalikan');

        // Tanpa deposit ditahan: complete tidak memberi peringatan deposit.
        $rentalNoDeposit = $this->returnRental($this->bookedRental());
        $complete = $this->actingAs($owner)->post(route('admin.rentals.complete', $rentalNoDeposit));
        $complete->assertSessionMissing('warning');
        $this->assertSame(RentalStatus::Completed, $rentalNoDeposit->refresh()->status);
    }

    public function test_deposit_proof_is_private_and_permission_protected(): void
    {
        Storage::fake('private');
        Storage::fake('public_uploads');

        $rental = $this->bookedRental();

        $response = $this->actingAs($this->makeUserWithRole('keuangan'))->post(
            route('admin.rentals.deposits.receive', $rental),
            [
                'amount' => 50000,
                'cash_account_id' => $this->account->id,
                'moved_at' => now()->subMinute()->format('Y-m-d H:i:s'),
                'proof' => UploadedFile::fake()->image('deposit.jpg', 100, 100),
            ],
        );

        $response->assertRedirect(route('admin.rentals.show', $rental));
        $response->assertSessionHasNoErrors();

        $movement = DepositMovement::query()->firstOrFail();
        $this->assertNotNull($movement->proof_path);
        Storage::disk('private')->assertExists($movement->proof_path);
        Storage::disk('public_uploads')->assertMissing($movement->proof_path);

        $this->actingAs($this->makeUserWithRole('keuangan'))
            ->get(route('admin.deposits.proof', $movement))
            ->assertOk();

        foreach (['admin_operasional', 'staf_gudang', 'pengurus'] as $role) {
            $this->actingAs($this->makeUserWithRole($role))
                ->get(route('admin.deposits.proof', $movement))
                ->assertForbidden();
        }
    }

    public function test_deposit_movements_are_restricted_by_rental_status(): void
    {
        $variant = $this->makeVariant($this->makeProduct(['price_per_day' => 50000, 'deposit' => 100000]), ['stock_total' => 20]);
        $customer = $this->makeCustomer();
        $today = CarbonImmutable::today();

        $draft = $this->rentals->create([
            'customer_id' => $customer->id,
            'event_start_date' => $today->addDays(10)->toDateString(),
            'event_end_date' => $today->addDays(10)->toDateString(),
            'start_date' => $today->addDays(6)->toDateString(),
            'end_date' => $today->addDays(12)->toDateString(),
            'items' => [['product_variant_id' => $variant->id, 'qty' => 1, 'price_per_day' => 50000]],
            'discount' => 0,
        ]);

        $payload = [
            'amount' => 10000,
            'cash_account_id' => $this->account->id,
            'moved_at' => now()->subMinute()->format('Y-m-d H:i:s'),
        ];

        try {
            $this->deposits->receive($draft, $payload);
            $this->fail('Deposit draft seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        $booked = $this->rentals->book($draft);

        try {
            $this->deposits->apply($booked, $payload);
            $this->fail('Pemakaian deposit saat booked seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('dikembalikan atau selesai', $exception->errors()['status'][0]);
        }

        $cancel = $this->rentals->cancel($booked, 'Batal uji');

        try {
            $this->deposits->receive($cancel, $payload);
            $this->fail('Deposit sewa cancelled seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }
    }

    private function bookedRental(): Rental
    {
        $variant = $this->makeVariant($this->makeProduct(['price_per_day' => 50000, 'deposit' => 100000]), ['stock_total' => 20]);
        $customer = $this->makeCustomer();
        $today = CarbonImmutable::today();

        $rental = $this->rentals->create([
            'customer_id' => $customer->id,
            'event_start_date' => $today->subDays(2)->toDateString(),
            'event_end_date' => $today->subDays(2)->toDateString(),
            'start_date' => $today->subDays(6)->toDateString(),
            'end_date' => $today->toDateString(),
            'items' => [[
                'product_variant_id' => $variant->id,
                'qty' => 1,
                'price_per_day' => 50000,
            ]],
            'discount' => 0,
        ]);

        return $this->rentals->book($rental);
    }

    private function returnRental(Rental $rental): Rental
    {
        $rental = $this->rentals->pickUp($rental);

        return $this->rentals->returnRental($rental, [
            'returned_at' => now()->format('Y-m-d H:i:s'),
        ]);
    }
}
