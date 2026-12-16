<?php

namespace App\Policies;

use App\Models\CashAccount;
use App\Models\User;

class CashAccountPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('cashaccount.manage')
            || $user->can('finance.dashboard.view')
            || $user->can('transaction.view');
    }

    public function view(User $user, CashAccount $cashAccount): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->can('cashaccount.manage');
    }

    public function update(User $user, CashAccount $cashAccount): bool
    {
        return $user->can('cashaccount.manage');
    }

    public function delete(User $user, CashAccount $cashAccount): bool
    {
        return $user->can('cashaccount.manage');
    }

    public function updateOpeningBalance(User $user, CashAccount $cashAccount): bool
    {
        return $user->hasRole('owner');
    }

    /**
     * Nomor rekening hanya boleh dilihat utuh oleh pemegang cashaccount.manage.
     */
    public function viewAccountNumber(User $user, CashAccount $cashAccount): bool
    {
        return $user->can('cashaccount.manage');
    }
}
