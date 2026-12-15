<?php

namespace App\Services;

use App\Models\BookingRequest;
use App\Models\Customer;
use Illuminate\Validation\ValidationException;

class CustomerService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Customer
    {
        return Customer::query()->create($this->normalizePayload($data));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Customer $customer, array $data): Customer
    {
        $customer->update($this->normalizePayload($data));

        return $customer->refresh();
    }

    /**
     * @throws ValidationException
     */
    public function delete(Customer $customer): void
    {
        if ($customer->rentals()->withTrashed()->exists()) {
            throw ValidationException::withMessages([
                'customer' => 'Pelanggan tidak dapat dihapus karena sudah memiliki riwayat sewa.',
            ]);
        }

        $customer->delete();
    }

    /**
     * Cari pelanggan lain dengan nomor telepon yang sama (berdasarkan digit, toleran format).
     */
    public function findDuplicatePhone(string $phone, ?int $ignoreCustomerId = null): ?Customer
    {
        $normalized = $this->normalizePhone($phone);

        if ($normalized === '') {
            return null;
        }

        $tail = substr($normalized, -8);

        return Customer::query()
            ->when($ignoreCustomerId !== null, fn ($query) => $query->whereKeyNot($ignoreCustomerId))
            ->where('phone', 'like', "%{$tail}%")
            ->get(['id', 'name', 'phone'])
            ->first(fn (Customer $candidate): bool => $this->normalizePhone($candidate->phone) === $normalized);
    }

    /**
     * Dipakai saat konversi ajuan: pakai ulang pelanggan berdasarkan nomor telepon,
     * atau buat baru dari data ajuan.
     *
     * @return array{customer: Customer, created: bool}
     */
    public function findOrCreateFromBookingRequest(BookingRequest $bookingRequest): array
    {
        $normalized = $this->normalizePhone($bookingRequest->phone);
        $tail = substr($normalized, -8);

        $existing = $normalized === ''
            ? null
            : Customer::query()
                ->where('phone', 'like', "%{$tail}%")
                ->lockForUpdate()
                ->get()
                ->first(fn (Customer $candidate): bool => $this->normalizePhone($candidate->phone) === $normalized);

        if ($existing) {
            return ['customer' => $existing, 'created' => false];
        }

        $customer = $this->create([
            'name' => $bookingRequest->name,
            'phone' => $bookingRequest->phone,
            'email' => $bookingRequest->email,
            'notes' => 'Dibuat otomatis dari ajuan sewa #'.$bookingRequest->id.'.',
        ]);

        return ['customer' => $customer, 'created' => true];
    }

    public function normalizePhone(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';

        if (str_starts_with($digits, '62')) {
            $digits = '0'.substr($digits, 2);
        }

        return $digits;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizePayload(array $data): array
    {
        foreach (['institution', 'email', 'address', 'id_card_no', 'notes'] as $field) {
            if (array_key_exists($field, $data) && is_string($data[$field])) {
                $trimmed = trim($data[$field]);
                $data[$field] = $trimmed === '' ? null : $trimmed;
            }
        }

        if (isset($data['name']) && is_string($data['name'])) {
            $data['name'] = trim($data['name']);
        }

        if (isset($data['phone']) && is_string($data['phone'])) {
            $data['phone'] = trim($data['phone']);
        }

        return $data;
    }
}
