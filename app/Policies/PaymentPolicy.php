<?php

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;

class PaymentPolicy
{
    public function record(User $user): bool
    {
        return $user->can('payment.manage');
    }

    public function void(User $user, Payment $payment): bool
    {
        return $user->can('payment.manage');
    }

    public function viewReceipt(User $user, Payment $payment): bool
    {
        return $user->can('invoice.view') || $user->can('payment.manage');
    }

    public function viewProof(User $user, Payment $payment): bool
    {
        return $user->can('payment.manage') || $user->can('transaction.view');
    }
}
