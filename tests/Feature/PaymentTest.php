<?php

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Models\ActivityLog;
use App\Models\CashAccount;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Rental;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\TransactionAttachment;
use App\Services\FinanceService;
use App\Services\PaymentService;
use App\Services\RentalService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithCatalogData;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use InteractsWithCatalogData;
    use RefreshDatabase;

    private RentalService $rentals;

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
        $this->payments = app(PaymentService::class);
        $this->finance = app(FinanceService::class);
        $this->account = CashAccount::query()->where('name', 'Kas Tunai')->firstOrFail();
    }

    public function test_partial_installment_then_paid_creates_receipt_income_transaction_and_balance(): void
    {
        $invoice = $this->bookedRental()->invoice()->firstOrFail();
        $this->assertSame(100000, $invoice->total);

        $first = $this->payments->record($invoice, $this->paymentData(40000));

        $invoice->refresh();
        $this->assertSame(40000, $invoice->paid);
        $this->assertSame(InvoiceStatus::Partial, $invoice->status);
        $this->assertSame(40000, $invoice->rental->paid_total);
        $this->assertSame(sprintf('KWT/%s/%s/0001', now()->format('Y'), now()->format('m')), $first->receipt->number);
        $this->assertNotNull($first->receipt->issued_at);

        $transaction = $first->transaction;
        $this->assertNotNull($transaction);
        $this->assertSame(sprintf('TRX/%s/%s/0001', now()->format('Y'), now()->format('m')), $transaction->code);
        $this->assertSame('income', $transaction->type->value);
        $this->assertSame('Pendapatan Sewa', $transaction->financeCategory->name);
        $this->assertTrue($transaction->is_system);
        $this->assertSame(Payment::class, $transaction->reference_type);
        $this->assertSame($first->id, $transaction->reference_id);
        $this->assertSame(40000, $transaction->amount);
        $this->assertSame($this->account->id, $transaction->cash_account_id);
        $this->assertSame($first->paid_at->toDateString(), $transaction->date->toDateString());
        $this->assertStringContainsString($invoice->rental->code, (string) $transaction->description);
        $this->assertStringContainsString('Pelanggan Uji', (string) $transaction->description);

        // Transaksi sistem tidak boleh diedit/hapus manual.
        foreach ([
            fn () => $this->finance->updateManualTransaction($transaction, ['amount' => 1]),
            fn () => $this->finance->deleteManualTransaction($transaction),
        ] as $illegal) {
            try {
                $illegal();
                $this->fail('Transaksi sistem seharusnya tidak dapat diubah manual.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('transaction', $exception->errors());
            }
        }
        $this->assertSame(40000, $transaction->refresh()->amount);

        $second = $this->payments->record($invoice, $this->paymentData(60000, 'transfer'));

        $invoice->refresh();
        $this->assertSame(100000, $invoice->paid);
        $this->assertSame(InvoiceStatus::Paid, $invoice->status);
        $this->assertSame(100000, $invoice->rental->paid_total);
        $this->assertSame(2, Receipt::query()->count());
        $this->assertSame(2, Transaction::query()->where('reference_type', Payment::class)->count());
        $this->assertSame(100000, $this->finance->accountBalance($this->account));
        $this->assertSame(100000, $this->finance->totalBalance());
        $this->assertNotSame($first->receipt->number, $second->receipt->number);
        $this->assertSame(2, ActivityLog::query()->where('action', 'payment.created')->count());
    }

    public function test_payment_validation_rejects_overpay_future_date_and_inactive_account(): void
    {
        $invoice = $this->bookedRental()->invoice()->firstOrFail();

        try {
            $this->payments->record($invoice, $this->paymentData(100001));
            $this->fail('Pembayaran melebihi tagihan seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('melebihi sisa tagihan', $exception->errors()['amount'][0] ?? '');
        }

        $this->payments->record($invoice, $this->paymentData(60000));

        try {
            $this->payments->record($invoice, $this->paymentData(40001));
            $this->fail('Pembayaran melebihi sisa setelah cicilan seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('melebihi sisa tagihan', $exception->errors()['amount'][0] ?? '');
        }

        try {
            $this->payments->record($invoice, $this->paymentData(10000, 'cash', now()->addDay()->format('Y-m-d H:i:s')));
            $this->fail('Tanggal pembayaran di masa depan seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('paid_at', $exception->errors());
        }

        $inactive = $this->makeCashAccount(['is_active' => false]);

        try {
            $this->payments->record($invoice, $this->paymentData(10000, 'cash', null, $inactive->id));
            $this->fail('Akun kas nonaktif seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('cash_account_id', $exception->errors());
        }

        // Form pembayaran biasa tidak menerima metode deposit.
        $response = $this->post(route('admin.invoices.payments.store', $invoice), $this->paymentData(10000, 'deposit'));
        $response->assertSessionHasErrors('method');
        $this->assertSame(1, Payment::query()->count());
        $this->assertSame(60000, $invoice->refresh()->paid);
    }

    public function test_void_marks_payment_receipt_and_transaction_then_recalculates_all_aggregates(): void
    {
        $invoice = $this->bookedRental()->invoice()->firstOrFail();
        $first = $this->payments->record($invoice, $this->paymentData(40000));
        $second = $this->payments->record($invoice, $this->paymentData(60000));

        $this->assertSame(InvoiceStatus::Paid, $invoice->refresh()->status);

        // Alasan wajib.
        try {
            $this->payments->void($first, '   ');
            $this->fail('Void tanpa alasan seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('void_reason', $exception->errors());
        }

        $this->payments->void($first, 'Salah input nominal');

        $first->refresh();
        $this->assertNotNull($first->voided_at);
        $this->assertSame(auth()->id(), $first->voided_by);
        $this->assertSame('Salah input nominal', $first->void_reason);
        $this->assertNotNull($first->receipt->refresh()->voided_at);
        $this->assertNotNull($first->transaction->refresh()->voided_at);
        $this->assertSame('Salah input nominal', $first->transaction->void_reason);

        $invoice->refresh();
        $this->assertSame(60000, $invoice->paid);
        $this->assertSame(InvoiceStatus::Partial, $invoice->status);
        $this->assertSame(60000, $invoice->rental->paid_total);
        $this->assertSame(60000, $this->finance->accountBalance($this->account));
        $this->assertSame(1, Payment::query()->notVoided()->count());
        $this->assertSame(1, Receipt::query()->notVoided()->count());
        $this->assertSame(1, Transaction::query()->notVoided()->where('reference_type', Payment::class)->count());

        try {
            $this->payments->void($first, 'Void lagi');
            $this->fail('Void dua kali seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('payment', $exception->errors());
        }

        $this->payments->void($second, 'Pembatalan kedua');

        $invoice->refresh();
        $this->assertSame(0, $invoice->paid);
        $this->assertSame(InvoiceStatus::Unpaid, $invoice->status);
        $this->assertSame(0, $invoice->rental->paid_total);
        $this->assertSame(0, $this->finance->accountBalance($this->account));
        $this->assertSame(2, ActivityLog::query()->where('action', 'payment.voided')->count());
    }

    public function test_client_token_prevents_double_payment_and_sequential_payments_use_invoice_lock(): void
    {
        $invoice = $this->bookedRental()->invoice()->firstOrFail();

        $data = $this->paymentData(60000);
        $data['client_token'] = 'token-klik-ganda-1';

        $first = $this->payments->record($invoice, $data);
        $second = $this->payments->record($invoice, $data);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Payment::query()->count());
        $this->assertSame(1, Receipt::query()->count());
        $this->assertSame(1, Transaction::query()->where('reference_type', Payment::class)->count());
        $this->assertSame(60000, $invoice->refresh()->paid);

        // Pembayaran berikutnya memakai lockForUpdate pada invoice dan tidak boleh melebihi sisa.
        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            $this->payments->record($invoice, $this->paymentData(50000));
            $this->fail('Pembayaran melebihi sisa setelah pembayaran pertama seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
        }

        $queries = collect(DB::getQueryLog())->pluck('query')->map(fn ($sql) => strtolower((string) $sql));
        DB::disableQueryLog();

        $this->assertTrue(
            $queries->contains(fn (string $sql): bool => str_contains($sql, 'invoices') && str_contains($sql, 'for update')),
            'record() harus memakai lockForUpdate pada baris invoice.',
        );
        $this->assertSame(60000, $invoice->refresh()->paid);
        $this->assertSame(1, Payment::query()->count());
    }

    public function test_proof_upload_is_private_and_linked_to_transaction_with_permission_protection(): void
    {
        Storage::fake('private');
        Storage::fake('public_uploads');

        $invoice = $this->bookedRental()->invoice()->firstOrFail();

        $file = UploadedFile::fake()->image('bukti-transfer.jpg', 120, 120);

        $response = $this->post(route('admin.invoices.payments.store', $invoice), array_merge(
            $this->paymentData(30000, 'transfer'),
            ['proof' => $file],
        ));

        $response->assertRedirect(route('admin.rentals.show', $invoice->rental_id));
        $response->assertSessionHasNoErrors();

        $payment = Payment::query()->firstOrFail();
        $this->assertNotNull($payment->proof_path);
        $this->assertStringStartsWith('payments/proofs/', $payment->proof_path);
        $this->assertStringEndsWith('.jpg', $payment->proof_path);
        Storage::disk('private')->assertExists($payment->proof_path);
        Storage::disk('public_uploads')->assertMissing($payment->proof_path);

        $attachment = TransactionAttachment::query()->firstOrFail();
        $this->assertSame($payment->proof_path, $attachment->path);
        $this->assertSame($payment->transaction->id, $attachment->transaction_id);
        $this->assertSame('image/jpeg', $attachment->mime);
        $this->assertGreaterThan(0, $attachment->size);

        // Keuangan dan owner (transaction.view) boleh; role lain 403.
        $allowed = ['keuangan', 'owner'];
        $denied = ['admin_operasional', 'staf_gudang', 'pengurus'];

        foreach ($allowed as $role) {
            $user = $this->makeUserWithRole($role);
            $this->actingAs($user)->get(route('admin.payments.proof', $payment))->assertOk();
        }

        foreach ($denied as $role) {
            $user = $this->makeUserWithRole($role);
            $this->actingAs($user)->get(route('admin.payments.proof', $payment))->assertForbidden();
        }

        // Kwitansi: admin_operasional (invoice.view) boleh, staf_gudang/pengurus 403.
        $this->actingAs($this->makeUserWithRole('admin_operasional'))
            ->get(route('admin.payments.receipt', $payment))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        foreach (['staf_gudang', 'pengurus'] as $role) {
            $this->actingAs($this->makeUserWithRole($role))
                ->get(route('admin.payments.receipt', $payment))
                ->assertForbidden();
        }

        auth()->logout();
        $this->get(route('admin.payments.proof', $payment))->assertRedirect(route('login'));
    }

    public function test_pdf_invoice_and_receipt_return_valid_pdf_for_normal_void_and_empty_optional_data(): void
    {
        Setting::set('company.logo_path', '');
        Setting::set('company.signature_path', '');
        Setting::set('company.bank_accounts', []);
        Setting::set('company.phone', '');
        Setting::set('company.email', '');

        $variant = $this->makeVariant($this->makeProduct(['price_per_day' => 50000, 'deposit' => 100000]), ['stock_total' => 10]);
        $customer = $this->makeCustomer([
            'name' => 'Nama Pelanggan Sangat Panjang '.str_repeat('X', 120),
            'institution' => str_repeat('Institusi Panjang ', 10),
            'address' => str_repeat('Alamat panjang sekali ', 12),
        ]);

        $rental = $this->rentals->book($this->rentals->create([
            'customer_id' => $customer->id,
            'event_start_date' => '2027-07-10',
            'event_end_date' => '2027-07-12',
            'start_date' => '2027-07-06',
            'end_date' => '2027-07-14',
            'items' => [[
                'product_variant_id' => $variant->id,
                'qty' => 2,
                'price_per_day' => 50000,
            ]],
            'discount' => 10000,
        ]));
        $invoice = $rental->invoice()->firstOrFail();
        $payment = $this->payments->record($invoice, $this->paymentData(50000));

        $invoiceResponse = $this->get(route('admin.invoices.pdf', $invoice));
        $invoiceResponse->assertOk();
        $this->assertSame('application/pdf', $invoiceResponse->headers->get('Content-Type'));
        $this->assertStringContainsString('inline', (string) $invoiceResponse->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', (string) $invoiceResponse->getContent());

        $downloadResponse = $this->get(route('admin.invoices.pdf', ['invoice' => $invoice, 'download' => 1]));
        $downloadResponse->assertOk();
        $this->assertStringContainsString('attachment', (string) $downloadResponse->headers->get('Content-Disposition'));

        $receiptResponse = $this->get(route('admin.payments.receipt', $payment));
        $receiptResponse->assertOk();
        $this->assertSame('application/pdf', $receiptResponse->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', (string) $receiptResponse->getContent());

        // Void: kwitansi dan invoice tetap menghasilkan PDF valid dengan stempel/watermark BATAL.
        $this->payments->void($payment, 'Dibatalkan untuk uji');
        $voidReceipt = $this->get(route('admin.payments.receipt', $payment));
        $voidReceipt->assertOk();
        $this->assertStringStartsWith('%PDF', (string) $voidReceipt->getContent());

        $voidInvoice = $this->get(route('admin.invoices.pdf', $invoice));
        $voidInvoice->assertOk();
        $this->assertStringStartsWith('%PDF', (string) $voidInvoice->getContent());

        // Invoice void juga valid.
        $rental2 = $this->rentals->book($this->rentals->create([
            'customer_id' => $customer->id,
            'event_start_date' => '2027-08-10',
            'event_end_date' => '2027-08-10',
            'start_date' => '2027-08-06',
            'end_date' => '2027-08-12',
            'items' => [[
                'product_variant_id' => $variant->id,
                'qty' => 1,
                'price_per_day' => 50000,
            ]],
        ]));
        $invoice2 = $rental2->invoice()->firstOrFail();
        $this->rentals->cancel($rental2, 'Batal untuk uji PDF');
        $this->get(route('admin.invoices.pdf', $invoice2))->assertOk();
    }

    public function test_invoice_and_payment_access_matrix_for_every_role(): void
    {
        $invoice = $this->bookedRental()->invoice()->firstOrFail();

        // Daftar invoice.
        foreach (['owner', 'admin_operasional', 'keuangan'] as $role) {
            $this->actingAs($this->makeUserWithRole($role))
                ->get(route('admin.invoices.index'))
                ->assertOk();
        }

        foreach (['staf_gudang', 'pengurus'] as $role) {
            $this->actingAs($this->makeUserWithRole($role))
                ->get(route('admin.invoices.index'))
                ->assertForbidden();
            $this->actingAs($this->makeUserWithRole($role))
                ->get(route('admin.invoices.pdf', $invoice))
                ->assertForbidden();
        }

        foreach (['owner', 'admin_operasional', 'keuangan'] as $role) {
            $this->actingAs($this->makeUserWithRole($role))
                ->get(route('admin.invoices.pdf', $invoice))
                ->assertOk();
        }

        // Hanya owner & keuangan yang dapat mencatat pembayaran / void.
        foreach (['admin_operasional', 'staf_gudang', 'pengurus'] as $role) {
            $this->actingAs($this->makeUserWithRole($role))
                ->post(route('admin.invoices.payments.store', $invoice), $this->paymentData(10000))
                ->assertForbidden();
        }
        $this->assertSame(0, Payment::query()->count());

        $this->actingAs($this->makeUserWithRole('keuangan'))
            ->post(route('admin.invoices.payments.store', $invoice), array_merge($this->paymentData(10000), ['client_token' => (string) Str::uuid()]))
            ->assertRedirect(route('admin.rentals.show', $invoice->rental_id));
        $this->assertSame(1, Payment::query()->count());
        $payment = Payment::query()->firstOrFail();

        foreach (['admin_operasional', 'staf_gudang', 'pengurus'] as $role) {
            $this->actingAs($this->makeUserWithRole($role))
                ->post(route('admin.payments.void', $payment), ['void_reason' => 'Uji'])
                ->assertForbidden();
        }
        $this->assertNull($payment->refresh()->voided_at);

        $this->actingAs($this->makeUserWithRole('owner'))
            ->post(route('admin.payments.void', $payment), ['void_reason' => 'Koreksi owner'])
            ->assertRedirect(route('admin.rentals.show', $invoice->rental_id));
        $this->assertNotNull($payment->refresh()->voided_at);

        // Admin operasional tetap bisa melihat invoice lanjutan tanpa hak bayar.
        $this->actingAs($this->makeUserWithRole('admin_operasional'))
            ->post(route('admin.invoices.payments.store', $invoice), $this->paymentData(10000))
            ->assertForbidden();
    }

    public function test_receipt_number_uses_issue_date_not_payment_date(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00:00'));

        $invoice = $this->bookedRental()->invoice()->firstOrFail();

        $payment = $this->payments->record($invoice, $this->paymentData(40000, 'cash', '2026-11-30 09:00:00'));

        $this->assertSame('KWT/2026/12/0001', $payment->receipt->number);
        $this->assertSame('2026-12-15', $payment->receipt->issued_at->toDateString());
        $this->assertSame('2026-11-30', $payment->paid_at->toDateString());

        $transaction = $payment->transaction;
        $this->assertSame('TRX/2026/11/0001', $transaction->code);
        $this->assertSame('2026-11-30', $transaction->date->toDateString());
    }

    public function test_zero_total_invoice_is_paid_and_rejects_payment(): void
    {
        $variant = $this->makeVariant($this->makeProduct(['price_per_day' => 50000]), ['stock_total' => 10]);

        $rental = $this->rentals->create([
            'customer_id' => $this->makeCustomer()->id,
            'event_start_date' => '2027-01-10',
            'event_end_date' => '2027-01-10',
            'start_date' => '2027-01-06',
            'end_date' => '2027-01-12',
            'items' => [[
                'product_variant_id' => $variant->id,
                'qty' => 1,
                'price_per_day' => 50000,
            ]],
            'discount' => 50000,
        ]);

        $rental = $this->rentals->book($rental);
        $invoice = $rental->invoice()->firstOrFail();

        $this->assertSame(0, $invoice->total);
        $this->assertSame(InvoiceStatus::Paid, $invoice->status);

        try {
            $this->payments->record($invoice, $this->paymentData(1000));
            $this->fail('Pembayaran pada invoice Rp 0 seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('sudah lunas', $exception->errors()['amount'][0] ?? '');
        }

        $this->assertSame(0, Payment::query()->count());
        $this->assertSame(InvoiceStatus::Paid, $invoice->refresh()->status);
    }

    private function bookedRental(): Rental
    {
        $variant = $this->makeVariant($this->makeProduct(['price_per_day' => 50000, 'deposit' => 100000]), ['stock_total' => 20]);
        $customer = $this->makeCustomer();

        $rental = $this->rentals->create([
            'customer_id' => $customer->id,
            'event_start_date' => '2027-01-10',
            'event_end_date' => '2027-01-10',
            'start_date' => '2027-01-06',
            'end_date' => '2027-01-12',
            'items' => [[
                'product_variant_id' => $variant->id,
                'qty' => 2,
                'price_per_day' => 50000,
            ]],
            'discount' => 0,
        ]);

        return $this->rentals->book($rental);
    }

    /**
     * @return array<string, mixed>
     */
    private function paymentData(int $amount, string $method = 'cash', ?string $paidAt = null, ?int $accountId = null): array
    {
        return [
            'amount' => $amount,
            'method' => $method,
            'paid_at' => $paidAt ?? now()->subMinute()->format('Y-m-d H:i:s'),
            'cash_account_id' => $accountId ?? $this->account->id,
            'note' => 'Pembayaran uji',
        ];
    }
}
