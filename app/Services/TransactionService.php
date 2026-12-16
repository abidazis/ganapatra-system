<?php

namespace App\Services;

use App\Enums\TransactionType;
use App\Models\CashAccount;
use App\Models\FinanceCategory;
use App\Models\Transaction;
use App\Models\TransactionAttachment;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class TransactionService
{
    public const MAX_ATTACHMENTS = 5;

    public function __construct(
        private FinanceService $finance,
        private NumberSequenceService $sequence,
        private ActivityLogger $logger,
        private PrivateFileService $files,
    ) {}

    /**
     * Tambah transaksi manual (pemasukan, pengeluaran, atau transfer antar akun).
     *
     * @param  array<string, mixed>  $data
     */
    public function createManual(array $data, int $userId): Transaction
    {
        $uploads = $this->normalizeFiles($data['attachments'] ?? []);

        return DB::transaction(function () use ($data, $uploads, $userId): Transaction {
            $payload = $this->validatePayload($data);
            $this->finance->assertPeriodOpen($payload['date'], 'date');

            if ($payload['type'] === TransactionType::Expense->value && $this->finance->requireProofExpense() && $uploads === []) {
                throw ValidationException::withMessages([
                    'attachments' => 'Pengeluaran manual wajib melampirkan minimal satu bukti.',
                ]);
            }

            if (count($uploads) > self::MAX_ATTACHMENTS) {
                throw ValidationException::withMessages([
                    'attachments' => 'Maksimal 5 lampiran per transaksi.',
                ]);
            }

            $effects = $this->effects(
                $payload['type'],
                $payload['amount'],
                $payload['cash_account_id'],
                $payload['transfer_account_id'],
            );
            $this->finance->lockAccountsAndAssertBalances($effects, 'amount');

            $type = TransactionType::from($payload['type']);

            $transaction = Transaction::query()->create([
                'code' => $this->sequence->next('TRX', $payload['date']),
                'date' => $payload['date']->toDateString(),
                'type' => $type->value,
                'finance_category_id' => $payload['finance_category_id'],
                'cash_account_id' => $payload['cash_account_id'],
                'transfer_account_id' => $payload['transfer_account_id'],
                'amount' => $payload['amount'],
                'description' => $payload['description'],
                'is_system' => false,
                'created_by' => $userId,
            ]);

            $this->storeAttachments($transaction, $uploads, $userId);

            $this->logger->log('transaction.created', $transaction, null, $this->snapshot($transaction->refresh()) + [
                'attachments' => $transaction->attachments()->pluck('original_name')->all(),
            ]);

            return $transaction->refresh()->load('attachments');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateManual(Transaction $transaction, array $data, int $userId): Transaction
    {
        $uploads = $this->normalizeFiles($data['attachments'] ?? []);

        return DB::transaction(function () use ($transaction, $data, $uploads, $userId): Transaction {
            $locked = Transaction::query()->whereKey($transaction->id)->lockForUpdate()->firstOrFail();
            $this->finance->assertManualEditable($locked);

            if ($locked->isVoided()) {
                throw ValidationException::withMessages([
                    'transaction' => 'Transaksi yang sudah di-void tidak dapat diubah.',
                ]);
            }

            $base = [
                'type' => $locked->type->value,
                'date' => $locked->date?->format('Y-m-d'),
                'amount' => (int) $locked->amount,
                'description' => (string) $locked->description,
                'cash_account_id' => (int) $locked->cash_account_id,
                'transfer_account_id' => $locked->transfer_account_id,
                'finance_category_id' => $locked->finance_category_id,
            ];

            $merged = array_merge($base, array_intersect_key($data, array_flip([
                'type',
                'date',
                'amount',
                'description',
                'cash_account_id',
                'transfer_account_id',
                'finance_category_id',
            ])));

            $payload = $this->validatePayload($merged);

            // Tanggal lama dan tanggal baru sama-sama harus di luar periode terkunci.
            $this->finance->assertPeriodOpen($locked->date, 'date');
            $this->finance->assertPeriodOpen($payload['date'], 'date');

            $existingCount = $locked->attachments()->count();

            if ($payload['type'] === TransactionType::Expense->value
                && $this->finance->requireProofExpense()
                && ($existingCount + count($uploads)) === 0) {
                throw ValidationException::withMessages([
                    'attachments' => 'Pengeluaran manual wajib melampirkan minimal satu bukti.',
                ]);
            }

            if ($existingCount + count($uploads) > self::MAX_ATTACHMENTS) {
                throw ValidationException::withMessages([
                    'attachments' => 'Maksimal 5 lampiran per transaksi.',
                ]);
            }

            $oldEffects = $this->effects(
                $locked->type->value,
                (int) $locked->amount,
                (int) $locked->cash_account_id,
                $locked->transfer_account_id ? (int) $locked->transfer_account_id : null,
            );
            $newEffects = $this->effects(
                $payload['type'],
                $payload['amount'],
                $payload['cash_account_id'],
                $payload['transfer_account_id'],
            );

            $deltas = [];
            foreach (array_unique(array_merge(array_keys($oldEffects), array_keys($newEffects))) as $accountId) {
                $diff = ($newEffects[$accountId] ?? 0) - ($oldEffects[$accountId] ?? 0);
                if ($diff !== 0) {
                    $deltas[(int) $accountId] = $diff;
                }
            }

            $this->finance->lockAccountsAndAssertBalances($deltas, 'amount');

            $old = $this->snapshot($locked);

            $locked->update([
                'date' => $payload['date']->toDateString(),
                'type' => $payload['type'],
                'finance_category_id' => $payload['finance_category_id'],
                'cash_account_id' => $payload['cash_account_id'],
                'transfer_account_id' => $payload['transfer_account_id'],
                'amount' => $payload['amount'],
                'description' => $payload['description'],
            ]);

            $this->storeAttachments($locked, $uploads, $userId);

            $this->logger->log('transaction.updated', $locked, $old, $this->snapshot($locked->refresh()));

            return $locked->refresh()->load('attachments');
        });
    }

    /**
     * Void transaksi manual dengan alasan wajib (tanggal asli transaksi dicek terhadap periode kunci).
     */
    public function voidManual(Transaction $transaction, string $reason, int $userId): Transaction
    {
        $this->finance->assertManualEditable($transaction);

        return $this->finance->voidTransaction($transaction, $reason, $userId);
    }

    /**
     * @param  list<UploadedFile>|mixed  $files
     */
    public function addAttachments(Transaction $transaction, mixed $files, int $userId): Transaction
    {
        $uploads = $this->normalizeFiles($files);

        if ($uploads === []) {
            throw ValidationException::withMessages([
                'attachments' => 'Pilih minimal satu berkas bukti.',
            ]);
        }

        return DB::transaction(function () use ($transaction, $uploads, $userId): Transaction {
            $locked = Transaction::query()->whereKey($transaction->id)->lockForUpdate()->firstOrFail();
            $this->finance->assertManualEditable($locked);

            if ($locked->isVoided()) {
                throw ValidationException::withMessages([
                    'transaction' => 'Transaksi yang sudah di-void tidak dapat ditambah lampiran.',
                ]);
            }

            if ($locked->attachments()->count() + count($uploads) > self::MAX_ATTACHMENTS) {
                throw ValidationException::withMessages([
                    'attachments' => 'Maksimal 5 lampiran per transaksi.',
                ]);
            }

            $this->storeAttachments($locked, $uploads, $userId);

            return $locked->refresh()->load('attachments');
        });
    }

    public function deleteAttachment(Transaction $transaction, TransactionAttachment $attachment, int $userId): void
    {
        DB::transaction(function () use ($transaction, $attachment, $userId): void {
            $locked = Transaction::query()->whereKey($transaction->id)->lockForUpdate()->firstOrFail();
            $this->finance->assertManualEditable($locked);

            if ($locked->isVoided()) {
                throw ValidationException::withMessages([
                    'transaction' => 'Transaksi yang sudah di-void tidak dapat diubah lampirannya.',
                ]);
            }

            $target = TransactionAttachment::query()
                ->where('transaction_id', $locked->id)
                ->whereKey($attachment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->type === TransactionType::Expense
                && $this->finance->requireProofExpense()
                && $locked->attachments()->count() <= 1) {
                throw ValidationException::withMessages([
                    'attachments' => 'Pengeluaran manual wajib menyisakan minimal satu bukti.',
                ]);
            }

            $snapshot = [
                'path' => $target->path,
                'original_name' => $target->original_name,
                'mime' => $target->mime,
                'size' => (int) $target->size,
            ];

            $target->delete();

            if ($snapshot['path'] && Storage::disk('private')->exists($snapshot['path'])) {
                Storage::disk('private')->delete($snapshot['path']);
            }

            $this->logger->log('transaction.attachment_deleted', $locked, $snapshot, null, $userId);
        });
    }

    /**
     * @param  list<UploadedFile>  $files
     */
    private function storeAttachments(Transaction $transaction, array $files, int $userId): void
    {
        foreach ($files as $file) {
            $path = $this->files->store($file, 'transactions/'.$transaction->id, 'attachments');
            $mime = $this->files->detectMime($file);
            $size = (int) ($file->getSize() ?: 0);
            $originalName = basename((string) $file->getClientOriginalName());
            $originalName = $originalName !== '' ? mb_substr($originalName, 0, 190) : 'bukti';

            $attachment = TransactionAttachment::query()->create([
                'transaction_id' => $transaction->id,
                'path' => $path,
                'original_name' => $originalName,
                'mime' => $mime,
                'size' => $size,
            ]);

            $this->logger->log('transaction.attachment_added', $transaction, null, [
                'attachment_id' => $attachment->id,
                'original_name' => $attachment->original_name,
                'mime' => $attachment->mime,
                'size' => (int) $attachment->size,
            ], $userId);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{type: string, date: CarbonImmutable, amount: int, description: string, cash_account_id: int, transfer_account_id: ?int, finance_category_id: ?int}
     */
    private function validatePayload(array $data): array
    {
        $type = (string) ($data['type'] ?? '');

        if (! in_array($type, [TransactionType::Income->value, TransactionType::Expense->value, TransactionType::Transfer->value], true)) {
            throw ValidationException::withMessages([
                'type' => 'Tipe transaksi tidak valid.',
            ]);
        }

        $amount = (int) ($data['amount'] ?? 0);

        if ($amount < 1) {
            throw ValidationException::withMessages([
                'amount' => 'Nominal transaksi minimal Rp 1.',
            ]);
        }

        try {
            $date = CarbonImmutable::parse((string) ($data['date'] ?? ''))->startOfDay();
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'date' => 'Tanggal transaksi tidak valid.',
            ]);
        }

        if ($date->gt(CarbonImmutable::today())) {
            throw ValidationException::withMessages([
                'date' => 'Tanggal transaksi tidak boleh di masa depan.',
            ]);
        }

        $description = trim((string) ($data['description'] ?? ''));

        if ($description === '') {
            throw ValidationException::withMessages([
                'description' => 'Deskripsi transaksi wajib diisi.',
            ]);
        }

        if (mb_strlen($description) < 10) {
            throw ValidationException::withMessages([
                'description' => 'Deskripsi transaksi minimal 10 karakter. Sertakan kode sewa/referensi bila koreksi.',
            ]);
        }

        $cashAccount = CashAccount::query()->find((int) ($data['cash_account_id'] ?? 0));

        if (! $cashAccount || ! $cashAccount->is_active) {
            throw ValidationException::withMessages([
                'cash_account_id' => 'Akun kas tidak ditemukan atau tidak aktif.',
            ]);
        }

        $transferAccountId = null;
        $categoryId = null;

        if ($type === TransactionType::Transfer->value) {
            $target = CashAccount::query()->find((int) ($data['transfer_account_id'] ?? 0));

            if (! $target || ! $target->is_active) {
                throw ValidationException::withMessages([
                    'transfer_account_id' => 'Akun kas tujuan tidak ditemukan atau tidak aktif.',
                ]);
            }

            if ((int) $target->id === (int) $cashAccount->id) {
                throw ValidationException::withMessages([
                    'transfer_account_id' => 'Akun asal dan tujuan transfer harus berbeda.',
                ]);
            }

            $transferAccountId = (int) $target->id;
        } else {
            $category = FinanceCategory::query()->find((int) ($data['finance_category_id'] ?? 0));

            if (! $category) {
                throw ValidationException::withMessages([
                    'finance_category_id' => 'Kategori keuangan tidak ditemukan.',
                ]);
            }

            if ($category->type?->value !== $type) {
                throw ValidationException::withMessages([
                    'finance_category_id' => 'Kategori tidak sesuai dengan tipe transaksi.',
                ]);
            }

            if (! $category->allow_manual) {
                throw ValidationException::withMessages([
                    'finance_category_id' => 'Kategori sistem ini hanya untuk transaksi otomatis dan tidak dapat dipakai manual.',
                ]);
            }

            if (! $category->is_active) {
                throw ValidationException::withMessages([
                    'finance_category_id' => 'Kategori keuangan tidak aktif.',
                ]);
            }

            $categoryId = (int) $category->id;
        }

        return [
            'type' => $type,
            'date' => $date,
            'amount' => $amount,
            'description' => $description,
            'cash_account_id' => (int) $cashAccount->id,
            'transfer_account_id' => $transferAccountId,
            'finance_category_id' => $categoryId,
        ];
    }

    /**
     * @return array<int, int>
     */
    private function effects(string $type, int $amount, int $cashAccountId, ?int $transferAccountId): array
    {
        return match ($type) {
            TransactionType::Income->value => [$cashAccountId => $amount],
            TransactionType::Expense->value => [$cashAccountId => -1 * $amount],
            default => array_filter([
                $cashAccountId => -1 * $amount,
                $transferAccountId ? (int) $transferAccountId : null => $amount,
            ], fn ($delta, $id): bool => $id !== null && $id !== '', ARRAY_FILTER_USE_BOTH),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Transaction $transaction): array
    {
        return [
            'code' => $transaction->code,
            'date' => $transaction->date?->format('Y-m-d'),
            'type' => $transaction->type?->value,
            'finance_category_id' => $transaction->finance_category_id,
            'cash_account_id' => $transaction->cash_account_id,
            'transfer_account_id' => $transaction->transfer_account_id,
            'amount' => (int) $transaction->amount,
            'description' => $transaction->description,
        ];
    }

    /**
     * @return list<UploadedFile>
     */
    private function normalizeFiles(mixed $files): array
    {
        if ($files instanceof UploadedFile) {
            return [$files];
        }

        if (! is_array($files)) {
            return [];
        }

        return array_values(array_filter($files, fn ($file): bool => $file instanceof UploadedFile));
    }
}
