<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DepositMovementRequest;
use App\Models\DepositMovement;
use App\Models\Rental;
use App\Services\DepositService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DepositController extends Controller
{
    public function __construct(private DepositService $deposits) {}

    public function receive(DepositMovementRequest $request, Rental $rental): RedirectResponse
    {
        $this->deposits->receive($rental, $this->payload($request));

        return redirect()->route('admin.rentals.show', $rental)
            ->with('success', 'Penerimaan deposit dicatat sebagai titipan.');
    }

    public function refund(DepositMovementRequest $request, Rental $rental): RedirectResponse
    {
        $this->deposits->refund($rental, $this->payload($request));

        return redirect()->route('admin.rentals.show', $rental)
            ->with('success', 'Pengembalian deposit dicatat.');
    }

    public function apply(DepositMovementRequest $request, Rental $rental): RedirectResponse
    {
        $movement = $this->deposits->apply($rental, $this->payload($request));

        return redirect()->route('admin.rentals.show', $rental)
            ->with('success', 'Deposit '.rupiah($movement->amount).' dipakai untuk membayar tagihan.');
    }

    public function proof(DepositMovement $deposit): StreamedResponse
    {
        Gate::authorize('viewProof', $deposit);

        abort_if(! $deposit->proof_path, 404, 'Bukti deposit tidak tersedia.');
        abort_unless(Storage::disk('private')->exists($deposit->proof_path), 404, 'Berkas bukti tidak ditemukan.');

        return Storage::disk('private')->response($deposit->proof_path);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(DepositMovementRequest $request): array
    {
        $data = $request->validated();

        if ($request->hasFile('proof')) {
            $data['proof_path'] = $this->deposits->storeProof($request->file('proof'));
        }

        unset($data['proof']);

        return $data;
    }
}
