<?php

namespace App\Services;

use App\Models\CashAccount;
use App\Models\DepositMovement;
use App\Models\MemberPayout;
use App\Models\Payment;
use App\Models\RentalRefund;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CashAccountService
{
    public function __construct(
        private FinanceService $finance,
        private ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): CashAccount
    {
        return DB::transaction(function () use ($data): CashAccount {
            $account = CashAccount::query()->create([
                'name' => trim((string) $data['name']),
                'type' => (string) $data['type'],
                'account_number' => $this->nullableString($data['account_number'] ?? null),
                'opening_balance' => (int) ($data['opening_balance'] ?? 0),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);

            $this->logger->log('cash_account.created', $account, null, $this->snapshot($account));

            return $account->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(CashAccount $account, array $data, User $actor): CashAccount
    {
        return DB::transaction(function () use ($account, $data, $actor): CashAccount {
            $locked = CashAccount::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();
            $old = $this->snapshot($locked);

            $updates = [];

            foreach (['name', 'type', 'account_number'] as $field) {
                if (array_key_exists($field, $data)) {
                    $updates[$field] = $field === 'account_number'
                        ? $this->nullableString($data[$field])
                        : trim((string) $data[$field]);
                }
            }

            if (array_key_exists('opening_balance', $data) && (int) $data['opening_balance'] !== (int) $locked->opening_balance) {
                if (! $actor->can('updateOpeningBalance', $locked)) {
                    throw new AuthorizationException('Hanya owner yang dapat mengubah saldo awal akun kas.');
                }

                $updates['opening_balance'] = (int) $data['opening_balance'];
            }

            if (array_key_exists('is_active', $data) && ! (bool) $data['is_active'] && $locked->is_active) {
                $this->assertCanDeactivate($locked);
                $updates['is_active'] = false;
            } elseif (array_key_exists('is_active', $data) && (bool) $data['is_active']) {
                $updates['is_active'] = true;
            }

            $locked->update($updates);

            $new = $this->snapshot($locked->refresh());

            if (array_key_exists('opening_balance', $updates)) {
                $this->logger->log('cash_account.opening_balance_updated', $locked, [
                    'opening_balance' => $old['opening_balance'],
                ], [
                    'opening_balance' => $new['opening_balance'],
                ]);
            }

            if ($old !== $new) {
                $this->logger->log('cash_account.updated', $locked, $old, $new);
            }

            return $locked->refresh();
        });
    }

    /**
     * Nonaktifkan akun hanya bila saldonya nol.
     */
    public function deactivate(CashAccount $account): CashAccount
    {
        return DB::transaction(function () use ($account): CashAccount {
            $locked = CashAccount::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();
            $this->assertCanDeactivate($locked);

            $old = $this->snapshot($locked);
            $locked->update(['is_active' => false]);
            $this->logger->log('cash_account.deactivated', $locked, $old, $this->snapshot($locked->refresh()));

            return $locked->refresh();
        });
    }

    public function delete(CashAccount $account): void
    {
        DB::transaction(function () use ($account): void {
            $locked = CashAccount::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();

            if ($this->isUsed($locked)) {
                throw ValidationException::withMessages([
                    'account' => 'Akun kas sudah dipakai transaksi atau dokumen. Nonaktifkan saja; akun tidak dapat dihapus.',
                ]);
            }

            if ((int) $locked->opening_balance !== 0) {
                throw ValidationException::withMessages([
                    'account' => 'Akun kas memiliki saldo awal tidak nol. Nolkan saldo awal atau nonaktifkan akun.',
                ]);
            }

            $snapshot = $this->snapshot($locked);
            $locked->delete();
            $this->logger->log('cash_account.deleted', $locked, $snapshot, null);
        });
    }

    public function assertCanDeactivate(CashAccount $account): void
    {
        $balance = $this->finance->accountBalance($account);

        if ($balance !== 0) {
            throw ValidationException::withMessages([
                'is_active' => 'Akun kas tidak dapat dinonaktifkan karena saldonya tidak nol ('.rupiah($balance).').',
            ]);
        }
    }

    public function isUsed(CashAccount $account): bool
    {
        $id = (int) $account->id;

        return Transaction::withTrashed()
            ->where(fn ($query) => $query->where('cash_account_id', $id)->orWhere('transfer_account_id', $id))
            ->exists()
            || Payment::query()->where('cash_account_id', $id)->exists()
            || DepositMovement::query()->where('cash_account_id', $id)->exists()
            || RentalRefund::query()->where('cash_account_id', $id)->exists()
            || MemberPayout::query()->where('cash_account_id', $id)->exists();
    }

    /**
     * Nomor rekening disamarkan bagi yang tidak memegang cashaccount.manage.
     */
    public function displayNumber(CashAccount $account, ?User $user): string
    {
        $number = trim((string) ($account->account_number ?? ''));

        if ($number === '') {
            return '-';
        }

        if ($user !== null && $user->can('viewAccountNumber', $account)) {
            return $number;
        }

        return static::maskNumber($number);
    }

    public static function maskNumber(string $number): string
    {
        $number = trim($number);
        $length = strlen($number);

        if ($length <= 4) {
            return str_repeat('*', $length);
        }

        return str_repeat('*', min(8, $length - 4)).substr($number, -4);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(CashAccount $account): array
    {
        return [
            'name' => $account->name,
            'type' => $account->type?->value,
            'account_number' => $account->account_number,
            'opening_balance' => (int) $account->opening_balance,
            'is_active' => (bool) $account->is_active,
        ];
    }

    private function nullableString(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed !== '' ? $trimmed : null;
    }
}
