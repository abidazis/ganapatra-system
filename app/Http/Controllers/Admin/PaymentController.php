<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StorePaymentRequest;
use App\Http\Requests\Admin\VoidPaymentRequest;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\PaymentService;
use App\Services\PdfService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentController extends Controller
{
    public function store(StorePaymentRequest $request, Invoice $invoice, PaymentService $payments): RedirectResponse
    {
        Gate::authorize('record', Payment::class);

        $data = $request->validated();

        if ($request->hasFile('proof')) {
            $data['proof_path'] = $payments->storeProof($request->file('proof'));
        }

        unset($data['proof']);
        $data['created_by'] = $request->user()?->id;

        $payment = $payments->record($invoice, $data);

        return redirect()
            ->route('admin.rentals.show', $invoice->rental_id)
            ->with('success', 'Pembayaran '.rupiah($payment->amount).' dicatat. Kwitansi '.($payment->receipt?->number ?? '-').' diterbitkan.');
    }

    public function void(VoidPaymentRequest $request, Payment $payment, PaymentService $payments): RedirectResponse
    {
        Gate::authorize('void', $payment);

        $payment = $payments->void($payment, (string) $request->validated('void_reason'));

        return redirect()
            ->route('admin.rentals.show', $payment->invoice->rental_id)
            ->with('success', 'Pembayaran berhasil di-void. Status invoice dan saldo kas telah dihitung ulang.');
    }

    public function receipt(Request $request, Payment $payment, PdfService $pdf): Response
    {
        Gate::authorize('viewReceipt', $payment);

        $payment->loadMissing('receipt');

        abort_if(! $payment->receipt, 404, 'Kwitansi tidak ditemukan.');

        return $pdf->receipt($payment->receipt, $request->boolean('download'));
    }

    public function proof(Payment $payment): StreamedResponse
    {
        Gate::authorize('viewProof', $payment);

        abort_if(! $payment->proof_path, 404, 'Bukti pembayaran tidak tersedia.');
        abort_unless(Storage::disk('private')->exists($payment->proof_path), 404, 'Berkas bukti tidak ditemukan.');

        return Storage::disk('private')->response($payment->proof_path);
    }
}
