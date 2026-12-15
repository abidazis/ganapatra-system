<?php

namespace App\Services;

use App\Models\Rental;

class RentalReturnService
{
    public function __construct(private RentalService $rentals) {}

    /**
     * Delegasi ke RentalService agar seluruh transisi status melewati satu pintu.
     *
     * @param  array<string, mixed>  $data
     */
    public function returnRental(Rental $rental, array $data): Rental
    {
        return $this->rentals->returnRental($rental, $data);
    }
}
