<?php

namespace App\Policies;

use App\Models\DepositMovement;
use App\Models\User;

class DepositMovementPolicy
{
    public function viewProof(User $user, DepositMovement $movement): bool
    {
        return $user->can('payment.manage') || $user->can('transaction.view');
    }
}
