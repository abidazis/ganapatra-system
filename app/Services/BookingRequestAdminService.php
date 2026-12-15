<?php

namespace App\Services;

use App\Enums\BookingRequestStatus;
use App\Enums\RentalSource;
use App\Models\BookingRequest;
use App\Models\Rental;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookingRequestAdminService
{
    public function __construct(
        private RentalService $rentals,
        private CustomerService $customers,
        private ActivityLogger $logger,
    ) {}

    public function updateStatus(BookingRequest $bookingRequest, string $status): BookingRequest
    {
        $newStatus = BookingRequestStatus::tryFrom($status);

        if (! $newStatus || $newStatus === BookingRequestStatus::Converted) {
            throw ValidationException::withMessages([
                'status' => 'Status ajuan tidak valid. Status dikonversi hanya terjadi melalui proses konversi.',
            ]);
        }

        return DB::transaction(function () use ($bookingRequest, $newStatus): BookingRequest {
            $booking = BookingRequest::query()
                ->whereKey($bookingRequest->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($booking->status === BookingRequestStatus::Converted || $booking->converted_rental_id !== null) {
                throw ValidationException::withMessages([
                    'status' => 'Ajuan yang sudah dikonversi tidak dapat diubah statusnya.',
                ]);
            }

            $oldStatus = $booking->status;
            $booking->update(['status' => $newStatus->value]);

            $this->logger->log('booking_request.status_updated', $booking, [
                'status' => $oldStatus->value,
            ], [
                'status' => $newStatus->value,
            ]);

            return $booking->refresh();
        });
    }

    /**
     * Konversi ajuan menjadi sewa draft. Hanya new/contacted dan hanya sekali (idempoten).
     *
     * @param  array<string, mixed>  $data
     */
    public function convert(BookingRequest $bookingRequest, array $data): Rental
    {
        return DB::transaction(function () use ($bookingRequest, $data): Rental {
            $booking = BookingRequest::query()
                ->whereKey($bookingRequest->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($booking->status === BookingRequestStatus::Converted || $booking->converted_rental_id !== null) {
                throw ValidationException::withMessages([
                    'booking_request' => 'Ajuan ini sudah pernah dikonversi menjadi sewa.',
                ]);
            }

            if (! in_array($booking->status, [BookingRequestStatus::Baru, BookingRequestStatus::Contacted], true)) {
                throw ValidationException::withMessages([
                    'booking_request' => 'Hanya ajuan berstatus Baru atau Dihubungi yang dapat dikonversi.',
                ]);
            }

            $eventStart = CarbonImmutable::parse($booking->start_date->format('Y-m-d'));
            $eventEnd = CarbonImmutable::parse($booking->end_date->format('Y-m-d'));
            $defaults = $this->rentals->defaultDatesForEvent($eventStart, $eventEnd);
            ['customer' => $customer, 'created' => $customerCreated] = $this->customers->findOrCreateFromBookingRequest($booking);

            $payload = array_merge($data, [
                'customer_id' => $customer->id,
                'source' => RentalSource::Landing->value,
                'booking_request_id' => $booking->id,
                'event_start_date' => $eventStart->toDateString(),
                'event_end_date' => $eventEnd->toDateString(),
                'start_date' => $data['start_date'] ?? $defaults['start_date'],
                'end_date' => $data['end_date'] ?? $defaults['end_date'],
            ]);
            unset($payload['new_customer']);

            $rental = $this->rentals->create($payload);

            $oldStatus = $booking->status;
            $booking->update([
                'status' => BookingRequestStatus::Converted->value,
                'converted_rental_id' => $rental->id,
            ]);

            $this->logger->log('booking_request.converted', $booking, [
                'status' => $oldStatus->value,
                'converted_rental_id' => null,
            ], [
                'status' => BookingRequestStatus::Converted->value,
                'converted_rental_id' => $rental->id,
                'rental_code' => $rental->code,
                'customer_created' => $customerCreated,
            ]);

            return $rental;
        });
    }
}
