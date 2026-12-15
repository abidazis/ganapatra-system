<?php

namespace App\Policies;

use App\Models\Invoice;
use App\Models\User;

class InvoicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('invoice.view');
    }

    public function view(User $user, Invoice $invoice): bool
    {
        return $user->can('invoice.view');
    }

    public function manage(User $user): bool
    {
        return $user->can('invoice.manage');
    }
}
