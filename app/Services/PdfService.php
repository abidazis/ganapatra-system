<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Setting;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

class PdfService
{
    /**
     * @var list<string>
     */
    private const BOOL_OPTIONS = ['isRemoteEnabled' => false];

    public function invoice(Invoice $invoice, bool $download = false): Response
    {
        $this->ensureStorageDirectories();

        $invoice->loadMissing([
            'rental.customer',
            'rental.items.variant.product',
        ]);

        $paid = (int) $invoice->paid;
        $total = (int) $invoice->total;

        $data = [
            'invoice' => $invoice,
            'rental' => $invoice->rental,
            'company' => $this->companyProfile(),
            'logoData' => $this->imageDataUri((string) Setting::get('company.logo_path', '')),
            'signatureData' => $this->imageDataUri((string) Setting::get('company.signature_path', '')),
            'bankAccounts' => $this->bankAccounts(),
            'dpMinPercent' => max(0, (int) Setting::get('rental.dp_min_percent', 30)),
            'paid' => $paid,
            'total' => $total,
            'remaining' => max(0, $total - $paid),
            'statusLabel' => $invoice->status->label(),
            'statusStamp' => match ($invoice->status) {
                InvoiceStatus::Paid => 'LUNAS',
                InvoiceStatus::Void => 'BATAL',
                default => 'BELUM LUNAS',
            },
            'isOverdue' => $invoice->isOverdue(),
        ];

        return $this->render('pdf.invoice', $data, 'invoice-'.$this->safeFilename($invoice->number).'.pdf', $download);
    }

    public function receipt(Receipt $receipt, bool $download = false): Response
    {
        $this->ensureStorageDirectories();

        $receipt->loadMissing([
            'payment.invoice.rental.customer',
            'payment.cashAccount',
            'payment.creator',
            'payment.voidedBy',
        ]);

        $payment = $receipt->payment;
        $invoice = $payment->invoice;

        $paidThroughThis = (int) Payment::query()
            ->where('invoice_id', $invoice->id)
            ->notVoided()
            ->where('id', '<=', $payment->id)
            ->sum('amount');

        $remainingAfter = max(0, (int) $invoice->total - $paidThroughThis);

        $data = [
            'receipt' => $receipt,
            'payment' => $payment,
            'invoice' => $invoice,
            'rental' => $invoice?->rental,
            'company' => $this->companyProfile(),
            'logoData' => $this->imageDataUri((string) Setting::get('company.logo_path', '')),
            'signatureData' => $this->imageDataUri((string) Setting::get('company.signature_path', '')),
            'remainingAfter' => $remainingAfter,
            'isVoid' => $payment->isVoided(),
            'issuedAt' => $receipt->issued_at ?? $payment->paid_at,
        ];

        return $this->render('pdf.kwitansi', $data, 'kwitansi-'.$this->safeFilename($receipt->number).'.pdf', $download);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function render(string $view, array $data, string $filename, bool $download): Response
    {
        $pdf = Pdf::loadView($view, $data)
            ->setPaper('a4')
            ->setOption('isRemoteEnabled', false)
            ->setOption('isPhpEnabled', false);

        $content = $pdf->output();
        $disposition = $download ? 'attachment' : 'inline';

        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition.'; filename="'.$filename.'"',
        ]);
    }

    /**
     * @return array{name: string, address: string, phone: string, email: string}
     */
    private function companyProfile(): array
    {
        return [
            'name' => (string) Setting::get('company.name', 'Ganapatra'),
            'address' => (string) Setting::get('company.address', ''),
            'phone' => (string) Setting::get('company.phone', ''),
            'email' => (string) Setting::get('company.email', ''),
        ];
    }

    /**
     * @return list<array{bank_name: string, account_number: string, account_name: string}>
     */
    private function bankAccounts(): array
    {
        $raw = Setting::get('company.bank_accounts', []);

        if (is_string($raw)) {
            $raw = json_decode($raw, true) ?: [];
        }

        if (! is_array($raw)) {
            return [];
        }

        $rows = [];

        foreach ($raw as $row) {
            if (! is_array($row)) {
                continue;
            }

            $bank = trim((string) ($row['bank_name'] ?? $row['bank'] ?? $row['name'] ?? ''));
            $number = trim((string) ($row['account_number'] ?? $row['number'] ?? ''));
            $holder = trim((string) ($row['account_name'] ?? $row['holder'] ?? ''));

            if ($bank === '' && $number === '') {
                continue;
            }

            $rows[] = [
                'bank_name' => $bank,
                'account_number' => $number,
                'account_name' => $holder,
            ];
        }

        return $rows;
    }

    /**
     * Baca logo/tanda tangan lokal sebagai data URI agar tidak memerlukan akses remote.
     */
    private function imageDataUri(string $path): ?string
    {
        $path = trim($path);

        if ($path === '') {
            return null;
        }

        $contents = null;

        foreach (['public_uploads', 'private'] as $disk) {
            try {
                if (Storage::disk($disk)->exists($path)) {
                    $contents = Storage::disk($disk)->get($path);
                    break;
                }
            } catch (\Throwable) {
                // Coba disk berikutnya.
            }
        }

        if ($contents === null && is_file($path)) {
            $contents = @file_get_contents($path);
        }

        if ($contents === null || $contents === '') {
            return null;
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->buffer($contents);

        if (! is_string($mime) || ! str_starts_with($mime, 'image/')) {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode($contents);
    }

    private function ensureStorageDirectories(): void
    {
        foreach ([storage_path('fonts'), storage_path('app/dompdf')] as $directory) {
            if (! is_dir($directory)) {
                @mkdir($directory, 0775, true);
            }
        }
    }

    private function safeFilename(string $value): string
    {
        return trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $value), '-') ?: 'dokumen';
    }
}
