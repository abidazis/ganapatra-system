<?php

namespace App\Http\Controllers\Admin\Finance;

use App\Http\Controllers\Controller;
use App\Models\TransactionAttachment;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TransactionAttachmentController extends Controller
{
    public function show(TransactionAttachment $attachment): StreamedResponse
    {
        $transaction = $attachment->transaction;

        abort_if(! $transaction, 404);
        Gate::authorize('viewProof', $transaction);

        abort_if(! $attachment->path || ! Storage::disk('private')->exists($attachment->path), 404, 'Berkas lampiran tidak ditemukan.');

        $headers = [
            'Content-Type' => $attachment->mime ?: 'application/octet-stream',
        ];

        if (request()->boolean('download')) {
            return Storage::disk('private')->download($attachment->path, $attachment->original_name ?: basename($attachment->path), $headers);
        }

        return Storage::disk('private')->response($attachment->path, $attachment->original_name ?: basename($attachment->path), $headers);
    }
}
