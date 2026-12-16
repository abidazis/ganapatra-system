<?php

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Enums\RentalStatus;
use App\Models\ActivityLog;
use App\Models\CashAccount;
use App\Models\Invoice;
use App\Models\ProductVariant;
use App\Models\Rental;
use App\Models\Setting;
use App\Services\DepositService;
use App\Services\InvoiceService;
use App\Services\PaymentService;
use App\Services\RentalService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithCatalogData;
use Tests\TestCase;

class InvoiceTest extends TestCase
{
    use InteractsWithCatalogData;
    use RefreshDatabase;

    private RentalService $rentals;

    private InvoiceService $invoices;

    private PaymentService $payments;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();
        $this->seedFinanceMasterData();
        $this->actingAs($this->makeUserWithRole('owner'));

        $this->rentals = app(RentalService::class);
        $this->invoices = app(InvoiceService::class);
        $this->payments = app(PaymentService::class);
    }

    public function test_invoice_is_issued_on_booking_with_sequence_number_due_date_and_excludes_deposit(): void
    {
        Setting::set('invoice.due_days', 3);

        $variant = $this->makeVariant($this->makeProduct(['price_per_day' => 50000, 'deposit' => 100000]), ['stock_total' => 10]);
        $customer = $this->makeCustomer(['name' => 'Pelanggan Invoice']);

        $rental = $this->rentals->create($this->payload($variant, $customer->id, [
            'event_start_date' => '2027-01-10',
            'event_end_date' => '2027-01-10',
            'start_date' => '2027-01-06',
            'end_date' => '2027-01-12',
            'items' => [[
                'product_variant_id' => $variant->id,
                'qty' => 2,
                'price_per_day' => 50000,
            ]],
            'discount' => 25000,
        ]));

        $this->assertNull($rental->invoice()->first());

        $rental = $this->rentals->book($rental);
        $rental->load('invoice');
        $invoice = $rental->invoice;

        $this->assertNotNull($invoice);
        $this->assertSame(sprintf('INV/%s/%s/0001', now()->format('Y'), now()->format('m')), $invoice->number);
        $this->assertSame(now()->toDateString(), $invoice->issue_date->toDateString());
        $this->assertSame(now()->addDays(3)->toDateString(), $invoice->due_date->toDateString());
        $this->assertSame(75000, $invoice->total); // 2 x 50.000 - 25.000, deposit tidak masuk
        $this->assertSame(0, $invoice->paid);
        $this->assertSame(InvoiceStatus::Unpaid, $invoice->status);
        $this->assertSame(200000, $rental->deposit);
        $this->assertNotSame($invoice->total, $rental->grand_total + $rental->deposit);
        $this->assertDatabaseHas('activity_logs', ['action' => 'invoice.issued', 'subject_type' => Invoice::class, 'subject_id' => $invoice->id]);

        // Idempoten: satu invoice per sewa.
        $again = $this->invoices->issueFor($rental);
        $this->assertSame($invoice->id, $again->id);
        $this->assertSame(1, Invoice::query()->where('rental_id', $rental->id)->count());

        // Nomor berurutan unik untuk sewa berikutnya.
        $rental2 = $this->rentals->create($this->payload($variant, $customer->id, [
            'event_start_date' => '2027-03-10',
            'event_end_date' => '2027-03-10',
            'start_date' => '2027-03-06',
            'end_date' => '2027-03-12',
        ]));
        $rental2 = $this->rentals->book($rental2);
        $this->assertSame(sprintf('INV/%s/%s/0002', now()->format('Y'), now()->format('m')), $rental2->invoice()->firstOrFail()->number);
    }

    public function test_issue_for_locks_rental_row(): void
    {
        $variant = $this->makeVariant($this->makeProduct(), ['stock_total' => 5]);
        $rental = $this->rentals->create($this->payload($variant, $this->makeCustomer()->id));
        $rental = $this->rentals->book($rental);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->invoices->issueFor($rental);
        $queries = collect(DB::getQueryLog())->pluck('query')->map(fn ($sql) => strtolower((string) $sql));
        DB::disableQueryLog();

        $this->assertTrue(
            $queries->contains(fn (string $sql): bool => str_contains($sql, 'rentals') && str_contains($sql, 'for update')),
            'issueFor harus memakai lockForUpdate pada baris rental.',
        );
    }

    public function test_sync_on_edit_penalty_below_paid_guard_and_paid_again(): void
    {
        $variant = $this->makeVariant($this->makeProduct(['price_per_day' => 50000, 'late_fee_per_day' => 10000]), ['stock_total' => 5]);
        $customer = $this->makeCustomer();
        $today = CarbonImmutable::today();

        $payload = [
            'customer_id' => $customer->id,
            'event_start_date' => $today->subDays(2)->toDateString(),
            'event_end_date' => $today->subDays(2)->toDateString(),
            'start_date' => $today->subDays(6)->toDateString(),
            'end_date' => $today->toDateString(),
            'items' => [[
                'product_variant_id' => $variant->id,
                'qty' => 2,
                'price_per_day' => 50000,
            ]],
            'discount' => 0,
        ];

        $rental = $this->rentals->book($this->rentals->create($payload));
        $invoice = $rental->invoice()->firstOrFail();
        $this->assertSame(100000, $invoice->total);

        $account = CashAccount::query()->firstOrFail();
        $this->payments->record($invoice, [
            'amount' => 40000,
            'method' => 'cash',
            'paid_at' => now()->subMinute()->format('Y-m-d H:i:s'),
            'cash_account_id' => $account->id,
        ]);
        $this->assertSame(InvoiceStatus::Partial, $invoice->refresh()->status);
        $this->assertSame(40000, $rental->refresh()->paid_total);

        // Edit diskon -> total invoice tersinkron.
        $updated = $this->rentals->update($rental, array_merge($payload, ['discount' => 50000]));
        $this->assertSame(50000, $updated->grand_total);
        $invoice->refresh();
        $this->assertSame(50000, $invoice->total);
        $this->assertSame(40000, $invoice->paid);
        $this->assertSame(InvoiceStatus::Partial, $invoice->status);

        // Edit yang membuat total < sudah dibayar ditolak.
        try {
            $this->rentals->update($updated, array_merge($payload, ['discount' => 80000]));
            $this->fail('Total baru di bawah pembayaran aktif seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('lebih kecil dari jumlah yang sudah dibayar', $exception->errors()['items'][0] ?? '');
        }
        $this->assertSame(50000, $invoice->refresh()->total);
        $this->assertSame(50000, Rental::query()->findOrFail($rental->id)->grand_total);

        $updated = $this->rentals->update($rental->refresh(), array_merge($payload, ['discount' => 20000]));
        $this->assertSame(80000, $invoice->refresh()->total);

        // Denda pengembalian menaikkan total; invoice lunas bisa kembali partial.
        $rental = $this->rentals->pickUp($updated);
        $rental = $this->rentals->returnRental($rental, [
            'returned_at' => now()->format('Y-m-d H:i:s'),
            'penalty_amount' => 30000,
        ]);
        $this->assertSame(110000, $rental->grand_total);
        $invoice->refresh();
        $this->assertSame(110000, $invoice->total);
        $this->assertSame(40000, $invoice->paid);
        $this->assertSame(InvoiceStatus::Partial, $invoice->status);

        $this->payments->record($invoice, [
            'amount' => 70000,
            'method' => 'transfer',
            'paid_at' => now()->subMinute()->format('Y-m-d H:i:s'),
            'cash_account_id' => $account->id,
        ]);
        $this->assertSame(InvoiceStatus::Paid, $invoice->refresh()->status);
        $this->assertSame(110000, $rental->refresh()->paid_total);
    }

    public function test_cancel_is_blocked_by_active_payment_or_held_deposit_and_voids_invoice_without_payment(): void
    {
        $variant = $this->makeVariant($this->makeProduct(['price_per_day' => 50000]), ['stock_total' => 10]);
        $customer = $this->makeCustomer();
        $account = CashAccount::query()->firstOrFail();

        $rentalPaid = $this->rentals->book($this->rentals->create($this->payload($variant, $customer->id, [
            'event_start_date' => '2027-04-10',
            'event_end_date' => '2027-04-10',
            'start_date' => '2027-04-06',
            'end_date' => '2027-04-12',
        ])));
        $invoice = $rentalPaid->invoice()->firstOrFail();

        $this->payments->record($invoice, [
            'amount' => 10000,
            'method' => 'cash',
            'paid_at' => now()->subMinute()->format('Y-m-d H:i:s'),
            'cash_account_id' => $account->id,
        ]);

        // Admin operasional saja tidak cukup untuk membatalkan sewa berpembayaran.
        $this->actingAs($this->makeUserWithRole('admin_operasional'));
        try {
            $this->rentals->cancel($rentalPaid, 'Batal');
            $this->fail('Pembatalan berpembayaran oleh admin operasional seharusnya ditolak.');
        } catch (AuthorizationException) {
            // Diperlukan rental.manage dan payment.manage.
        }
        $this->assertSame(InvoiceStatus::Partial, $invoice->refresh()->status);
        $this->assertSame(RentalStatus::Booked, $rentalPaid->refresh()->status);

        $this->actingAs($this->makeUserWithRole('owner'));
        $payment = $invoice->payments()->firstOrFail();
        $cancelled = $this->rentals->cancelWithRefund($rentalPaid, [
            'cancel_reason' => 'Acara batal',
            'refund_amount' => 10000,
            'cash_account_id' => $account->id,
            'method' => 'cash',
            'refunded_at' => now()->format('Y-m-d H:i:s'),
        ]);
        $this->assertSame(RentalStatus::Cancelled, $cancelled->status);
        $this->assertSame(10000, $cancelled->refunded_amount);
        $this->assertSame(0, $cancelled->forfeited_amount);
        $this->assertNull($payment->refresh()->voided_at);
        $this->assertSame(InvoiceStatus::Void, $invoice->refresh()->status);
        $this->assertDatabaseHas('activity_logs', ['action' => 'invoice.voided', 'subject_type' => Invoice::class, 'subject_id' => $invoice->id]);

        // Tanpa pembayaran -> invoice langsung void saat cancel.
        $rentalNoPay = $this->rentals->book($this->rentals->create($this->payload($variant, $customer->id, [
            'event_start_date' => '2027-05-10',
            'event_end_date' => '2027-05-10',
            'start_date' => '2027-05-06',
            'end_date' => '2027-05-12',
        ])));
        $invoiceNoPay = $rentalNoPay->invoice()->firstOrFail();
        $this->rentals->cancel($rentalNoPay, 'Batal tanpa bayar');
        $this->assertSame(InvoiceStatus::Void, $invoiceNoPay->refresh()->status);

        // Deposit yang masih ditahan juga memblokir pembatalan.
        $rentalDeposit = $this->rentals->book($this->rentals->create($this->payload($variant, $customer->id, [
            'event_start_date' => '2027-06-10',
            'event_end_date' => '2027-06-10',
            'start_date' => '2027-06-06',
            'end_date' => '2027-06-12',
        ])));
        app(DepositService::class)->receive($rentalDeposit, [
            'amount' => 50000,
            'cash_account_id' => $account->id,
            'moved_at' => now()->subMinute()->format('Y-m-d H:i:s'),
        ]);

        try {
            $this->rentals->cancel($rentalDeposit, 'Batal ada deposit');
            $this->fail('Pembatalan dengan deposit ditahan seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('kembalikan deposit terlebih dahulu', strtolower($exception->errors()['status'][0] ?? ''));
        }
        $this->assertSame(RentalStatus::Booked, $rentalDeposit->refresh()->status);
    }

    public function test_backfill_command_creates_invoices_for_old_rentals_using_created_date(): void
    {
        Setting::set('invoice.due_days', 3);

        $rental = $this->makeRental([
            'status' => RentalStatus::Booked->value,
            'subtotal' => 50000,
            'grand_total' => 50000,
            'created_at' => '2026-10-05 09:00:00',
            'updated_at' => '2026-10-05 09:00:00',
        ]);
        $rental->forceFill(['created_at' => '2026-10-05 09:00:00', 'updated_at' => '2026-10-05 09:00:00'])->save();

        $pickedUp = $this->makeRental([
            'status' => RentalStatus::PickedUp->value,
            'subtotal' => 75000,
            'grand_total' => 75000,
        ]);
        $pickedUp->forceFill(['created_at' => '2026-11-02 10:00:00', 'updated_at' => '2026-11-02 10:00:00'])->save();

        // Draft dan cancelled tidak dibuatkan invoice.
        $this->makeRental(['status' => RentalStatus::Draft->value]);
        $this->makeRental(['status' => RentalStatus::Cancelled->value]);

        $this->artisan('invoices:backfill', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame(0, Invoice::query()->count());

        $this->artisan('invoices:backfill')->assertSuccessful();

        $invoice = Invoice::query()->where('rental_id', $rental->id)->firstOrFail();
        $this->assertSame('2026-10-05', $invoice->issue_date->toDateString());
        $this->assertSame('2026-10-08', $invoice->due_date->toDateString());
        $this->assertSame(50000, $invoice->total);
        $this->assertSame(InvoiceStatus::Unpaid, $invoice->status);
        $this->assertStringStartsWith('INV/2026/10/', $invoice->number);

        $pickedUpInvoice = Invoice::query()->where('rental_id', $pickedUp->id)->firstOrFail();
        $this->assertSame('2026-11-02', $pickedUpInvoice->issue_date->toDateString());
        $this->assertSame('2026-11-05', $pickedUpInvoice->due_date->toDateString());
        $this->assertStringStartsWith('INV/2026/11/', $pickedUpInvoice->number);

        $this->assertSame(2, Invoice::query()->count());

        // Dijalankan ulang tidak membuat duplikat.
        $this->artisan('invoices:backfill')->assertSuccessful();
        $this->assertSame(2, Invoice::query()->count());
        $this->assertGreaterThanOrEqual(1, ActivityLog::query()->where('action', 'invoice.issued')->count());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(ProductVariant $variant, int $customerId, array $overrides = []): array
    {
        return array_replace([
            'customer_id' => $customerId,
            'event_start_date' => '2027-01-10',
            'event_end_date' => '2027-01-10',
            'start_date' => '2027-01-06',
            'end_date' => '2027-01-12',
            'items' => [[
                'product_variant_id' => $variant->id,
                'qty' => 1,
                'price_per_day' => 50000,
            ]],
            'discount' => 0,
        ], $overrides);
    }
}
