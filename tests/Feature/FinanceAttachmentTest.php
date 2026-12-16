<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\CashAccount;
use App\Models\FinanceCategory;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\User;
use App\Services\TransactionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithCatalogData;
use Tests\TestCase;

class FinanceAttachmentTest extends TestCase
{
    use InteractsWithCatalogData;
    use RefreshDatabase;

    private TransactionService $transactions;

    private CashAccount $cash;

    private FinanceCategory $incomeCategory;

    private FinanceCategory $expenseCategory;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');
        Storage::fake('public_uploads');

        $this->seedRoles();
        $this->seedFinanceMasterData();
        $this->actingAs($this->makeUserWithRole('keuangan'));

        $this->transactions = app(TransactionService::class);
        $this->cash = CashAccount::query()->where('name', 'Kas Tunai')->firstOrFail();
        $this->cash->update(['opening_balance' => 1000000]);
        $this->incomeCategory = FinanceCategory::query()->where('name', 'Lain-lain')->where('type', 'income')->firstOrFail();
        $this->expenseCategory = FinanceCategory::query()->where('name', 'Operasional')->where('type', 'expense')->firstOrFail();
    }

    public function test_attachments_use_private_disk_mime_extension_and_limits(): void
    {
        $fakeImage = UploadedFile::fake()->image('screenshot.jpg', 20, 20);
        $disguised = new UploadedFile($fakeImage->getRealPath(), 'palsu.php', null, null, true);

        $transaction = $this->createExpense('Pengeluaran dengan lampiran berekstensi palsu', [$disguised]);

        $attachment = $transaction->attachments()->firstOrFail();
        $this->assertMatchesRegularExpression('/\.(jpg|png)$/', $attachment->path);
        $this->assertStringNotContainsString('.php', $attachment->path);
        $this->assertStringStartsWith('transactions/'.$transaction->id.'/', $attachment->path);
        Storage::disk('private')->assertExists($attachment->path);
        Storage::disk('public_uploads')->assertMissing($attachment->path);
        $this->assertStringStartsWith('image/', (string) $attachment->mime);

        // MIME bukan berdasarkan nama file: berkas teks ditolak.
        try {
            $this->createExpense('Pengeluaran dengan berkas teks bukan bukti', [
                UploadedFile::fake()->create('dokumen.txt', 10, 'text/plain'),
            ]);
            $this->fail('Berkas selain JPG/PNG/PDF seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('JPG, PNG, atau PDF', $exception->errors()['attachments'][0] ?? '');
        }

        // Ukuran > 2 MB ditolak.
        try {
            $this->createExpense('Pengeluaran dengan berkas terlalu besar', [
                UploadedFile::fake()->createWithContent('besar.pdf', '%PDF-1.4'."\n".str_repeat('A', 2 * 1024 * 1024 + 100)),
            ]);
            $this->fail('Berkas lebih dari 2 MB seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('2 MB', $exception->errors()['attachments'][0] ?? '');
        }

        // Maksimal 5 lampiran per transaksi (total).
        $three = $this->createExpense('Pengeluaran dengan tiga lampiran awal', [
            UploadedFile::fake()->image('a.jpg', 10, 10),
            UploadedFile::fake()->image('b.png', 10, 10),
            UploadedFile::fake()->image('c.jpg', 10, 10),
        ]);
        $this->assertSame(3, $three->attachments()->count());

        try {
            $this->transactions->addAttachments($three, [
                UploadedFile::fake()->image('d.jpg', 10, 10),
                UploadedFile::fake()->image('e.jpg', 10, 10),
                UploadedFile::fake()->image('f.jpg', 10, 10),
            ], auth()->id());
            $this->fail('Total lebih dari 5 lampiran seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('Maksimal 5', $exception->errors()['attachments'][0] ?? '');
        }
        $this->assertSame(3, $three->attachments()->count());

        $this->transactions->addAttachments($three, [
            UploadedFile::fake()->image('d.jpg', 402, 10),
            UploadedFile::fake()->image('e.jpg', 10, 10),
        ], auth()->id());
        $this->assertSame(5, $three->attachments()->count());
    }

    public function test_attachment_access_is_permission_protected_and_inline_preview_works(): void
    {
        $transaction = $this->createTransactionWithImage();
        $attachment = $transaction->attachments()->firstOrFail();

        $response = $this->get(route('admin.finance.attachments.show', $attachment));
        $response->assertOk();
        $this->assertStringStartsWith('image/', (string) $response->headers->get('Content-Type'));

        $download = $this->get(route('admin.finance.attachments.show', ['attachment' => $attachment, 'download' => 1]));
        $download->assertOk();
        $this->assertStringContainsString('attachment', strtolower((string) $download->headers->get('Content-Disposition')));

        $paymentOnly = User::factory()->create(['is_active' => true]);
        $paymentOnly->givePermissionTo('payment.manage');
        $this->actingAs($paymentOnly)->get(route('admin.finance.attachments.show', $attachment))->assertOk();

        foreach (['pengurus', 'admin_operasional', 'staf_gudang'] as $role) {
            $this->actingAs($this->makeUserWithRole($role))
                ->get(route('admin.finance.attachments.show', $attachment))
                ->assertForbidden();
        }
    }

    public function test_attachment_deletion_is_logged_and_require_proof_setting_enforced(): void
    {
        $transaction = $this->createTransactionWithImage();
        $attachment = $transaction->attachments()->firstOrFail();
        $path = $attachment->path;

        $this->transactions->deleteAttachment($transaction, $attachment, auth()->id());

        $this->assertDatabaseMissing('transaction_attachments', ['id' => $attachment->id]);
        Storage::disk('private')->assertMissing($path);

        $log = ActivityLog::query()->where('action', 'transaction.attachment_deleted')->latest('id')->firstOrFail();
        $this->assertSame($path, $log->old_values['path']);
        $this->assertSame($transaction->id, $log->subject_id);

        // Setting require_proof_expense = 1 mewajibkan minimal satu lampiran.
        Setting::set('finance.require_proof_expense', 1);

        try {
            $this->createExpense('Pengeluaran wajib bukti tanpa lampiran sama sekali');
            $this->fail('Pengeluaran tanpa bukti seharusnya ditolak saat setting aktif.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('wajib melampirkan', $exception->errors()['attachments'][0] ?? '');
        }

        $withProof = $this->createExpense('Pengeluaran wajib bukti dengan satu lampiran', [
            UploadedFile::fake()->image('bukti.jpg', 10, 10),
        ]);
        $onlyAttachment = $withProof->attachments()->firstOrFail();

        try {
            $this->transactions->deleteAttachment($withProof, $onlyAttachment, auth()->id());
            $this->fail('Menghapus lampiran terakhir pengeluaran wajib bukti seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('minimal satu bukti', $exception->errors()['attachments'][0] ?? '');
        }
        $this->assertDatabaseHas('transaction_attachments', ['id' => $onlyAttachment->id]);

        // Dua lampiran: satu boleh dihapus, tersisa satu.
        $this->transactions->addAttachments($withProof, [UploadedFile::fake()->image('tambahan.jpg', 10, 10)], auth()->id());
        $this->transactions->deleteAttachment($withProof, $onlyAttachment, auth()->id());
        $this->assertSame(1, $withProof->attachments()->count());

        // Transaksi sistem tidak dapat ditambah/dihapus lampiran lewat modul manual.
        $system = Transaction::query()->create([
            'code' => 'TRX/2026/12/8888',
            'date' => now()->toDateString(),
            'type' => 'income',
            'finance_category_id' => $this->incomeCategory->id,
            'cash_account_id' => $this->cash->id,
            'amount' => 5000,
            'description' => 'Transaksi sistem uji lampiran manual',
            'is_system' => true,
        ]);

        try {
            $this->transactions->addAttachments($system, [UploadedFile::fake()->image('x.jpg', 10, 10)], auth()->id());
            $this->fail('Transaksi sistem seharusnya tidak bisa ditambah lampiran manual.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('sistem', strtolower($exception->errors()['transaction'][0] ?? ''));
        }
    }

    public function test_http_upload_and_delete_attachment_flow(): void
    {
        $transaction = $this->createExpense('Pengeluaran untuk uji unggah lampiran HTTP');

        $upload = $this->post(route('admin.finance.transactions.attachments.store', $transaction), [
            'attachments' => [UploadedFile::fake()->image('bukti-http.jpg', 20, 20)],
        ]);
        $upload->assertRedirect(route('admin.finance.transactions.show', $transaction));
        $upload->assertSessionHasNoErrors();

        $attachment = $transaction->attachments()->firstOrFail();
        Storage::disk('private')->assertExists($attachment->path);

        $delete = $this->delete(route('admin.finance.transactions.attachments.destroy', [$transaction, $attachment]));
        $delete->assertRedirect(route('admin.finance.transactions.show', $transaction));
        $this->assertDatabaseMissing('transaction_attachments', ['id' => $attachment->id]);
    }

    /**
     * @param  list<UploadedFile>  $attachments
     */
    private function createExpense(string $description, array $attachments = []): Transaction
    {
        return $this->transactions->createManual([
            'type' => 'expense',
            'date' => now()->toDateString(),
            'amount' => 10000,
            'description' => $description,
            'cash_account_id' => $this->cash->id,
            'finance_category_id' => $this->expenseCategory->id,
            'attachments' => $attachments,
        ], auth()->id());
    }

    private function createTransactionWithImage(): Transaction
    {
        return $this->createExpense('Pengeluaran dengan gambar bukti pratinjau', [
            UploadedFile::fake()->image('bukti.jpg', 30, 30),
        ]);
    }
}
