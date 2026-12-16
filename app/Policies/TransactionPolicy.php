<?php

namespace App\Policies;

use App\Models\Transaction;
use App\Models\User;

class TransactionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('transaction.view');
    }

    public function view(User $user, Transaction $transaction): bool
    {
        return $user->can('transaction.view');
    }

    public function create(User $user): bool
    {
        return $user->can('transaction.manage');
    }

    public function update(User $user, Transaction $transaction): bool
    {
        return $user->can('transaction.manage') && ! $transaction->is_system;
    }

    public function void(User $user, Transaction $transaction): bool
    {
        return $user->can('transaction.manage') && ! $transaction->is_system;
    }

    public function manageAttachments(User $user, Transaction $transaction): bool
    {
        return $user->can('transaction.manage') && ! $transaction->is_system;
    }

    public function viewProof(User $user, Transaction $transaction): bool
    {
        return $user->can('transaction.view') || $user->can('payment.manage');
    }
}
