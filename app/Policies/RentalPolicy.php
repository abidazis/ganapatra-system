<?php

namespace App\Policies;

use App\Enums\RentalStatus;
use App\Models\Rental;
use App\Models\User;

class RentalPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('rental.view');
    }

    public function view(User $user, Rental $rental): bool
    {
        return $user->can('rental.view');
    }

    public function create(User $user): bool
    {
        return $user->can('rental.manage');
    }

    public function update(User $user, Rental $rental): bool
    {
        return $user->can('rental.manage')
            && in_array($rental->status, [RentalStatus::Draft, RentalStatus::Booked], true);
    }

    public function updateMembers(User $user, Rental $rental): bool
    {
        return $user->can('rental.manage')
            && in_array($rental->status, [
                RentalStatus::Draft,
                RentalStatus::Booked,
                RentalStatus::PickedUp,
                RentalStatus::Returned,
            ], true);
    }

    public function delete(User $user, Rental $rental): bool
    {
        return $user->can('rental.manage') && $rental->status === RentalStatus::Draft;
    }

    public function book(User $user, Rental $rental): bool
    {
        return $user->can('rental.manage') && $rental->status === RentalStatus::Draft;
    }

    public function pickUp(User $user, Rental $rental): bool
    {
        return $user->can('rental.status.update') && $rental->status === RentalStatus::Booked;
    }

    public function complete(User $user, Rental $rental): bool
    {
        return $user->can('rental.status.update') && $rental->status === RentalStatus::Returned;
    }

    public function cancel(User $user, Rental $rental): bool
    {
        return $user->can('rental.manage')
            && in_array($rental->status, [RentalStatus::Draft, RentalStatus::Booked], true);
    }

    public function processReturn(User $user, Rental $rental): bool
    {
        return $user->can('return.manage') && $rental->status === RentalStatus::PickedUp;
    }
}
