<?php

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Enums\RentalStatus;
use App\Models\CashAccount;
use App\Models\FinanceCategory;
use App\Models\Invoice;
use App\Models\Rental;
use App\Models\Transaction;
use App\Services\DepositService;
use App\Services\FinancePeriod;
use App\Services\FinanceService;
use App\Services\PaymentService;
use App\Services\RentalService;
use App\Services\TransactionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithCatalogData;
use Tests\TestCase;

class FinanceDashboardTest extends TestCase
{
    use InteractsWithCatalogData;
    use RefreshDatabase;

    private FinanceService $finance;

    private TransactionService $transactions;

    private RentalService $rentals;

    private PaymentService $payments;

    private DepositService $deposits;

    private CashAccount $cash;

    private CashAccount $bank;

    private FinanceCategory $incomeCategory;

    private FinanceCategory $expenseCategory;

    private Rental $rentalDeposit;

    private Invoice $invoiceDeposit;

    private Invoice $invoiceReceivable;

    private string $rentalCode;

    private string $customerName = 'Pelanggan Rahasia Utama';

    private string $transactionDescription = 'Pemasukan rahasia dari sponsor internal';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-16 10:00:00'));

        $this->seedRoles();
        $this->seedFinanceMasterData();
        $this->actingAs($this->makeUserWithRole('owner'));

        $this->finance = app(FinanceService::class);
        $this->transactions = app(TransactionService::class);
        $this->rentals = app(RentalService::class);
        $this->payments = app(PaymentService::class);
        $this->deposits = app(DepositService::class);

        $this->cash = CashAccount::query()->where('name', 'Kas Tunai')->firstOrFail();
        $this->bank = CashAccount::query()->where('name', 'Bank')->firstOrFail();
        $this->cash->update(['opening_balance' => 1000000, 'account_number' => 'BANK-RAHASIA-001']);
        $this->bank->update(['opening_balance' => 500000]);

        $this->incomeCategory = FinanceCategory::query()->where('name', 'Lain-lain')->where('type', 'income')->firstOrFail();
        $this->expenseCategory = FinanceCategory::query()->where('name', 'Operasional')->where('type', 'expense')->firstOrFail();

        $this->buildDataset();
    }

    public function test_dashboard_exact_figures_exclude_transfer_void_and_non_profit_categories(): void
    {
        $period = FinancePeriod::fromRequest([]);
        $dashboard = $this->finance->dashboard($period, true, true, true);

        // Pemasukan laba: pembayaran via deposit 50.000 + manual 200.000 = 250.000.
        // Pengeluaran laba: manual 80.000. Transfer, void, dan kategori titipan tidak ikut.
        $this->assertSame(250000, $dashboard['summary']['income']);
        $this->assertSame(80000, $dashboard['summary']['expense']);
        $this->assertSame(170000, $dashboard['summary']['net']);

        $this->assertSame(1690000, $dashboard['cash']['total']);
        $balances = collect($dashboard['cash']['accounts'])->pluck('balance', 'name');
        $this->assertSame(1040000, $balances['Kas Tunai']);
        $this->assertSame(650000, $balances['Bank']);

        $this->assertSame(110000, $dashboard['receivables']['total']);
        $this->assertSame(1, $dashboard['receivables']['overdue_count']);
        $this->assertSame(60000, $dashboard['receivables']['overdue_total']);

        $this->assertSame(20000, $dashboard['held_deposit']);
        $this->assertSame(0, $dashboard['share_liability']);
        $this->assertSame(1670000, $dashboard['net_common_cash']);

        $this->assertCount(12, $dashboard['monthly_flow']);
        $currentMonth = collect($dashboard['monthly_flow'])->last();
        $this->assertSame('2026-12', $currentMonth['key']);
        $this->assertSame(250000, $currentMonth['income']);
        $this->assertSame(80000, $currentMonth['expense']);

        $this->assertSame([
            ['name' => 'Operasional', 'total' => 80000],
        ], $dashboard['expense_by_category']);

        $this->assertCount(8, $dashboard['latest_transactions']);
        $voided = collect($dashboard['latest_transactions'])->firstWhere('is_voided', true);
        $this->assertNotNull($voided);
        $this->assertSame(70000, $voided['amount']);

        $this->assertCount(1, $dashboard['overdue_invoices']);
        $this->assertSame($this->invoiceReceivable->number, $dashboard['overdue_invoices'][0]['number']);
        $this->assertSame(60000, $dashboard['overdue_invoices'][0]['remaining']);

        $this->assertSame(0, count($dashboard['upcoming_returns']));

        // Periode lain: bulan lalu kosong, tahun ini sama dengan bulan ini.
        $lastMonth = $this->finance->periodSummary(FinancePeriod::fromRequest(['period' => 'last_month']));
        $this->assertSame(0, $lastMonth['income']);
        $this->assertSame(0, $lastMonth['expense']);

        $year = $this->finance->periodSummary(FinancePeriod::fromRequest(['period' => 'year']));
        $this->assertSame(250000, $year['income']);
        $this->assertSame(80000, $year['expense']);
    }

    public function test_period_filter_isolates_date_range_and_http_renders(): void
    {
        // Tambah pemasukan bulan lalu (tidak masuk periode bulan ini, tetapi masuk saldo kas).
        $this->transactions->createManual([
            'type' => 'income',
            'date' => '2026-11-10',
            'amount' => 300000,
            'description' => 'Pemasukan bulan lalu untuk uji filter periode',
            'cash_account_id' => $this->cash->id,
            'finance_category_id' => $this->incomeCategory->id,
        ], auth()->id());

        $current = $this->finance->periodSummary(FinancePeriod::fromRequest([]));
        $this->assertSame(250000, $current['income']);
        $this->assertSame(80000, $current['expense']);

        $lastMonth = $this->finance->periodSummary(FinancePeriod::fromRequest(['period' => 'last_month']));
        $this->assertSame(300000, $lastMonth['income']);
        $this->assertSame(0, $lastMonth['expense']);
        $this->assertSame(300000, $lastMonth['net']);

        $year = $this->finance->periodSummary(FinancePeriod::fromRequest(['period' => 'year']));
        $this->assertSame(550000, $year['income']);
        $this->assertSame(80000, $year['expense']);

        $custom = $this->finance->periodSummary(FinancePeriod::fromRequest([
            'period' => 'custom',
            'from' => '2026-12-01',
            'to' => '2026-12-31',
        ]));
        $this->assertSame(250000, $custom['income']);
        $this->assertSame(80000, $custom['expense']);

        // Saldo kas adalah posisi saat ini sehingga ikut mencakup pemasukan bulan lalu.
        $this->assertSame(1990000, $this->finance->cashBalances()['total']);
        $this->assertSame(1970000, $this->finance->dashboard(FinancePeriod::fromRequest([]))['net_common_cash']);

        $this->actingAs($this->makeUserWithRole('keuangan'))->get(route('admin.finance.dashboard'))
            ->assertOk()
            ->assertSee('Rp 1.990.000')
            ->assertSee('Rp 1.970.000')
            ->assertSee('Rp 250.000')
            ->assertSee('Rp 80.000')
            ->assertSee('Rp 170.000');

        $this->actingAs($this->makeUserWithRole('keuangan'))
            ->get(route('admin.finance.dashboard', ['period' => 'custom', 'from' => '2026-12-31', 'to' => '2026-12-01']))
            ->assertSessionHasErrors('to');

        $this->actingAs($this->makeUserWithRole('keuangan'))
            ->get(route('admin.finance.dashboard', ['period' => 'last_month']))
            ->assertOk()
            ->assertSee('Bulan lalu');
    }

    public function test_pengurus_only_sees_aggregates_without_sensitive_data_in_html_or_json(): void
    {
        $pengurus = $this->makeUserWithRole('pengurus');

        $response = $this->actingAs($pengurus)->get(route('admin.finance.dashboard'));
        $response->assertOk();
        $response->assertSee('Saldo Kas');
        $response->assertSee('Rp 1.690.000');
        $response->assertSee('Rp 250.000');
        $response->assertSee('Rp 80.000');
        $response->assertSee('Rp 170.000');
        $response->assertSee('Rp 110.000');
        $response->assertSee('Rp 20.000');
        $response->assertSee('Rp 1.670.000');
        $response->assertSee('Kewajiban V');

        $html = (string) $response->getContent();

        foreach ([
            $this->customerName,
            'Pelanggan Piutang Dua',
            $this->rentalCode,
            $this->transactionDescription,
            'BANK-RAHASIA-001',
            'TRX/',
            $this->invoiceReceivable->number,
            'Invoice jatuh tempo',
            'Transaksi terbaru',
            'Sewa harus kembali',
        ] as $secret) {
            $this->assertStringNotContainsString($secret, $html, "Data sensitif '{$secret}' tidak boleh muncul untuk pengurus.");
        }

        // JSON data grafik hanya berisi agregat.
        $this->assertMatchesRegularExpression('/<script type="application\/json" id="finance-chart-data">(.*?)<\/script>/s', $html);
        preg_match('/<script type="application\/json" id="finance-chart-data">(.*?)<\/script>/s', $html, $matches);
        $json = json_decode(trim($matches[1]), true);
        $this->assertIsArray($json);
        $this->assertSame(['monthly', 'expenseCategories'], array_keys($json));

        $encoded = json_encode($json);
        foreach ([$this->customerName, $this->rentalCode, $this->transactionDescription, 'BANK-RAHASIA-001', 'TRX/', $this->invoiceReceivable->number] as $secret) {
            $this->assertStringNotContainsString($secret, $encoded);
        }
    }

    public function test_authorization_matrix_for_all_roles(): void
    {
        $owner = $this->makeUserWithRole('owner');
        $keuangan = $this->makeUserWithRole('keuangan');
        $admin = $this->makeUserWithRole('admin_operasional');
        $gudang = $this->makeUserWithRole('staf_gudang');
        $pengurus = $this->makeUserWithRole('pengurus');

        $transaction = Transaction::query()->firstOrFail();

        $routeExpectations = [
            ['GET', route('admin.finance.dashboard'), ['owner' => 200, 'keuangan' => 200, 'pengurus' => 200, 'admin' => 403, 'gudang' => 403]],
            ['GET', route('admin.finance.transactions.index'), ['owner' => 200, 'keuangan' => 200, 'pengurus' => 403, 'admin' => 403, 'gudang' => 403]],
            ['GET', route('admin.finance.transactions.create'), ['owner' => 200, 'keuangan' => 200, 'pengurus' => 403, 'admin' => 403, 'gudang' => 403]],
            ['GET', route('admin.finance.transactions.show', $transaction), ['owner' => 200, 'keuangan' => 200, 'pengurus' => 403, 'admin' => 403, 'gudang' => 403]],
            ['GET', route('admin.finance.accounts.index'), ['owner' => 200, 'keuangan' => 200, 'pengurus' => 403, 'admin' => 403, 'gudang' => 403]],
            ['GET', route('admin.finance.accounts.create'), ['owner' => 200, 'keuangan' => 200, 'pengurus' => 403, 'admin' => 403, 'gudang' => 403]],
            ['GET', route('admin.finance.categories.index'), ['owner' => 200, 'keuangan' => 200, 'pengurus' => 403, 'admin' => 403, 'gudang' => 403]],
            ['GET', route('admin.finance.settings.edit'), ['owner' => 200, 'keuangan' => 403, 'pengurus' => 403, 'admin' => 403, 'gudang' => 403]],
        ];

        $users = ['owner' => $owner, 'keuangan' => $keuangan, 'pengurus' => $pengurus, 'admin' => $admin, 'gudang' => $gudang];

        foreach ($routeExpectations as [$method, $url, $expectations]) {
            foreach ($expectations as $role => $status) {
                $this->actingAs($users[$role])->call($method, $url)->assertStatus($status);
            }
        }

        // Mutasi hanya untuk transaction.manage (owner & keuangan).
        $this->actingAs($admin)->post(route('admin.finance.transactions.store'), [])->assertForbidden();
        $this->actingAs($gudang)->post(route('admin.finance.transactions.store'), [])->assertForbidden();
        $this->actingAs($pengurus)->post(route('admin.finance.transactions.store'), [])->assertForbidden();
        $this->actingAs($admin)->post(route('admin.finance.accounts.store'), [])->assertForbidden();
        $this->actingAs($gudang)->post(route('admin.finance.categories.store'), [])->assertForbidden();
    }

    public function test_dashboard_query_count_does_not_grow_with_larger_dataset(): void
    {
        $keuangan = $this->makeUserWithRole('keuangan');

        // Pemanasan cache permission.
        $this->actingAs($keuangan)->get(route('admin.finance.dashboard'))->assertOk();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($keuangan)->get(route('admin.finance.dashboard'))->assertOk();
        $baseQueries = count(DB::getQueryLog());

        // Tambah banyak transaksi dan invoice untuk memastikan tidak ada N+1.
        $rows = [];
        for ($i = 0; $i < 30; $i++) {
            $rows[] = [
                'code' => sprintf('TRX/2026/12/9%03d', $i),
                'date' => '2026-12-15',
                'type' => $i % 2 === 0 ? 'income' : 'expense',
                'finance_category_id' => $i % 2 === 0 ? $this->incomeCategory->id : $this->expenseCategory->id,
                'cash_account_id' => $this->cash->id,
                'amount' => 1000 + $i,
                'description' => 'Transaksi massal untuk uji jumlah query dashboard '.$i,
                'is_system' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        DB::table('transactions')->insert($rows);

        $customer = $this->makeCustomer(['name' => 'Pelanggan Massal']);
        for ($i = 0; $i < 10; $i++) {
            $rental = Rental::query()->create([
                'code' => sprintf('SWA/2026/12/8%03d', $i),
                'customer_id' => $customer->id,
                'start_date' => '2026-12-10',
                'end_date' => '2026-12-12',
                'event_start_date' => '2026-12-11',
                'event_end_date' => '2026-12-11',
                'pricing_mode' => 'per_package',
                'status' => RentalStatus::Booked->value,
                'subtotal' => 50000,
                'discount' => 0,
                'deposit' => 0,
                'penalty_total' => 0,
                'grand_total' => 50000,
                'paid_total' => 0,
                'source' => 'manual',
            ]);

            Invoice::query()->create([
                'number' => sprintf('INV/2026/12/8%03d', $i),
                'rental_id' => $rental->id,
                'issue_date' => '2026-12-01',
                'due_date' => '2026-12-05',
                'total' => 50000,
                'paid' => 0,
                'status' => InvoiceStatus::Unpaid->value,
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($keuangan)->get(route('admin.finance.dashboard'))->assertOk();
        $largerQueries = count(DB::getQueryLog());

        $this->assertLessThanOrEqual($baseQueries + 2, $largerQueries, "Jumlah query dashboard tidak boleh bertambah seiring data (awal {$baseQueries}, besar {$largerQueries}).");
        $this->assertLessThanOrEqual(45, $baseQueries);
    }

    private function buildDataset(): void
    {
        $rentalProduct = $this->makeProduct([
            'price_per_day' => 100000,
            'deposit' => 100000,
            'late_fee_per_day' => 0,
        ]);
        $variant = $this->makeVariant($rentalProduct, ['stock_total' => 20]);
        $customer = $this->makeCustomer(['name' => $this->customerName]);

        $this->rentalDeposit = $this->rentals->book($this->rentals->create([
            'customer_id' => $customer->id,
            'event_start_date' => '2026-12-12',
            'event_end_date' => '2026-12-12',
            'start_date' => '2026-12-08',
            'end_date' => '2026-12-14',
            'items' => [[
                'product_variant_id' => $variant->id,
                'qty' => 1,
                'price_per_day' => 100000,
            ]],
            'discount' => 0,
        ]));
        $this->rentalCode = $this->rentalDeposit->code;
        $this->invoiceDeposit = $this->rentalDeposit->invoice()->firstOrFail();

        // Deposit diterima (titipan), lalu barang kembali, lalu dipakai 50.000 dan dikembalikan 30.000.
        $this->deposits->receive($this->rentalDeposit, [
            'amount' => 100000,
            'cash_account_id' => $this->cash->id,
            'moved_at' => now()->subMinutes(5)->format('Y-m-d H:i:s'),
        ]);

        $pickedUp = $this->rentals->pickUp($this->rentalDeposit);
        $returned = $this->rentals->returnRental($pickedUp, [
            'returned_at' => now()->format('Y-m-d H:i:s'),
        ]);

        $this->deposits->apply($returned, [
            'amount' => 50000,
            'cash_account_id' => $this->cash->id,
            'moved_at' => now()->subMinutes(4)->format('Y-m-d H:i:s'),
        ]);

        $this->deposits->refund($returned, [
            'amount' => 30000,
            'cash_account_id' => $this->cash->id,
            'moved_at' => now()->subMinutes(3)->format('Y-m-d H:i:s'),
        ]);

        // Pemasukan manual 200.000 dan pengeluaran manual 80.000.
        $this->transactions->createManual([
            'type' => 'income',
            'date' => '2026-12-16',
            'amount' => 200000,
            'description' => $this->transactionDescription,
            'cash_account_id' => $this->cash->id,
            'finance_category_id' => $this->incomeCategory->id,
        ], auth()->id());

        $this->transactions->createManual([
            'type' => 'expense',
            'date' => '2026-12-16',
            'amount' => 80000,
            'description' => 'Pembelian perlengkapan operasional bulanan',
            'cash_account_id' => $this->cash->id,
            'finance_category_id' => $this->expenseCategory->id,
        ], auth()->id());

        // Transfer antar akun 150.000 (tidak masuk laba).
        $this->transactions->createManual([
            'type' => 'transfer',
            'date' => '2026-12-16',
            'amount' => 150000,
            'description' => 'Transfer kas tunai ke rekening bank organisasi',
            'cash_account_id' => $this->cash->id,
            'transfer_account_id' => $this->bank->id,
        ], auth()->id());

        // Pemasukan yang di-void tidak dihitung.
        $voided = $this->transactions->createManual([
            'type' => 'income',
            'date' => '2026-12-16',
            'amount' => 70000,
            'description' => 'Pemasukan salah input yang nantinya di-void',
            'cash_account_id' => $this->bank->id,
            'finance_category_id' => $this->incomeCategory->id,
        ], auth()->id());
        $this->transactions->voidManual($voided, 'Salah input pemasukan', auth()->id());

        // Sewa kedua belum dibayar 60.000; invoice dibuat jatuh tempo kemarin.
        $productTwo = $this->makeProduct(['price_per_day' => 60000, 'deposit' => 0]);
        $variantTwo = $this->makeVariant($productTwo, ['stock_total' => 10]);
        $customerTwo = $this->makeCustomer(['name' => 'Pelanggan Piutang Dua']);

        $rentalTwo = $this->rentals->book($this->rentals->create([
            'customer_id' => $customerTwo->id,
            'event_start_date' => '2026-12-26',
            'event_end_date' => '2026-12-26',
            'start_date' => '2026-12-22',
            'end_date' => '2026-12-28',
            'items' => [[
                'product_variant_id' => $variantTwo->id,
                'qty' => 1,
                'price_per_day' => 60000,
            ]],
            'discount' => 0,
        ]));
        $this->invoiceReceivable = $rentalTwo->invoice()->firstOrFail()->refresh();
        $this->invoiceReceivable->update(['due_date' => '2026-12-15']);

        // Sewa cancelled dengan invoice unpaid sintetis: tidak boleh masuk piutang.
        $cancelledRental = $this->makeRental([
            'code' => 'SWA/2026/12/CANCEL99',
            'customer_id' => $customer->id,
            'status' => RentalStatus::Cancelled->value,
            'subtotal' => 999000,
            'grand_total' => 999000,
        ]);
        Invoice::query()->create([
            'number' => 'INV/9999/12/0001',
            'rental_id' => $cancelledRental->id,
            'issue_date' => '2026-12-01',
            'due_date' => '2026-12-05',
            'total' => 999000,
            'paid' => 0,
            'status' => InvoiceStatus::Unpaid->value,
        ]);
    }
}
