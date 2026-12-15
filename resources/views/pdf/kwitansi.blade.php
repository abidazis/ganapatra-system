@php
    $isPerDay = ($rental->pricing_mode ?? 'per_package') === 'per_day';
    $paymentDate = $payment->paid_at ?? $issuedAt;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Kwitansi {{ $receipt->number }}</title>
    <style>
        @page { margin: 32px 40px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #1e293b; line-height: 1.5; }
        .header { width: 100%; border-bottom: 2px solid #0f172a; padding-bottom: 10px; margin-bottom: 16px; }
        .header td { vertical-align: top; }
        .company-name { font-size: 17px; font-weight: bold; color: #0f172a; }
        .muted { color: #64748b; }
        .title { text-align: right; font-size: 22px; font-weight: bold; letter-spacing: 3px; color: #0f172a; }
        .meta { text-align: right; color: #475569; margin-top: 4px; }
        .stamp { display: inline-block; margin-top: 8px; padding: 4px 14px; border: 2px solid #b91c1c; color: #b91c1c; font-weight: bold; font-size: 13px; letter-spacing: 2px; border-radius: 4px; }
        .watermark { position: fixed; top: 40%; left: 0; right: 0; text-align: center; font-size: 110px; font-weight: bold; color: #fecaca; letter-spacing: 14px; }
        .box { border: 1px solid #cbd5e1; border-radius: 8px; padding: 16px 18px; }
        .row { width: 100%; margin-bottom: 10px; }
        .row td { vertical-align: top; padding: 4px 0; }
        .label { width: 30%; color: #64748b; }
        .amount-box { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px 14px; margin: 12px 0; }
        .amount-number { font-size: 20px; font-weight: bold; color: #0f172a; }
        .words { font-style: italic; color: #334155; margin-top: 4px; }
        table.detail { width: 100%; border-collapse: collapse; margin-top: 8px; }
        table.detail th { background: #0f172a; color: #ffffff; font-size: 9px; text-transform: uppercase; letter-spacing: 0.5px; padding: 6px; text-align: left; }
        table.detail td { border-bottom: 1px solid #e2e8f0; padding: 6px; }
        .right { text-align: right; }
        .signature { width: 100%; margin-top: 34px; }
        .signature td { vertical-align: top; }
        .signature-box { width: 200px; text-align: center; float: right; }
        .signature-space { height: 62px; }
        .small { font-size: 9px; color: #64748b; }
    </style>
</head>
<body>
    @if ($isVoid)
        <div class="watermark">BATAL</div>
    @endif

    <table class="header">
        <tr>
            <td style="width: 60%;">
                @if ($logoData)
                    <img src="{{ $logoData }}" alt="Logo {{ $company['name'] }}" style="max-height: 52px; max-width: 160px; margin-bottom: 4px;">
                @endif
                <div class="company-name">{{ $company['name'] }}</div>
                @if ($company['address'] !== '')
                    <div class="muted">{{ $company['address'] }}</div>
                @endif
                <div class="muted">
                    @if ($company['phone'] !== '')Telp: {{ $company['phone'] }}@endif
                    @if ($company['email'] !== '') &nbsp;·&nbsp; {{ $company['email'] }}@endif
                </div>
            </td>
            <td style="width: 40%;" class="right">
                <div class="title">KWITANSI</div>
                <div class="meta"><strong>{{ $receipt->number }}</strong></div>
                <div class="meta">Tanggal: {{ ($paymentDate ?? $issuedAt)?->translatedFormat('d M Y H:i') }}</div>
                @if ($isVoid)
                    <div class="stamp">BATAL</div>
                @endif
            </td>
        </tr>
    </table>

    <div class="box">
        <table class="row">
            <tr>
                <td class="label">Diterima dari</td>
                <td><strong>{{ $rental?->customer?->name ?? '-' }}</strong>
                    @if ($rental?->customer?->institution)
                        <span class="muted">· {{ $rental->customer->institution }}</span>
                    @endif
                </td>
            </tr>
            <tr>
                <td class="label">Untuk pembayaran</td>
                <td>
                    Pembayaran sewa <strong>{{ $rental?->code ?? '-' }}</strong>
                    @if ($invoice)
                        (Invoice {{ $invoice->number }})
                    @endif
                </td>
            </tr>
            <tr>
                <td class="label">Metode pembayaran</td>
                <td>{{ $payment->method?->label() ?? '-' }}@if ($payment->cashAccount) · {{ $payment->cashAccount->name }}@endif</td>
            </tr>
            @if ($payment->note)
                <tr>
                    <td class="label">Catatan</td>
                    <td>{{ $payment->note }}</td>
                </tr>
            @endif
            @if ($isVoid)
                <tr>
                    <td class="label" style="color: #b91c1c;">Dibatalkan</td>
                    <td style="color: #b91c1c;">
                        {{ $payment->voided_at?->translatedFormat('d M Y H:i') }}
                        @if ($payment->void_reason)
                            · Alasan: {{ $payment->void_reason }}
                        @endif
                    </td>
                </tr>
            @endif
        </table>

        <div class="amount-box">
            <div class="amount-number">{{ rupiah($payment->amount) }}</div>
            <div class="words">Terbilang: {{ terbilang($payment->amount) }}</div>
        </div>

        <table class="detail">
            <thead>
                <tr>
                    <th style="width: 55%;">Keterangan</th>
                    <th style="width: 25%;" class="right">Jumlah</th>
                    <th style="width: 20%;" class="right">Sisa Tagihan</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>
                        {{ $isVoid ? 'Pembayaran (DIBATALKAN)' : 'Pembayaran sewa '.($rental?->code ?? '') }}
                        @if ($invoice)
                            <div class="small">Total invoice {{ rupiah($invoice->total) }} · Sudah dibayar (aktif) {{ rupiah($invoice->paid) }}</div>
                        @endif
                    </td>
                    <td class="right">{{ rupiah($payment->amount) }}</td>
                    <td class="right">{{ $isVoid ? '-' : rupiah($remainingAfter) }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    <table class="signature">
        <tr>
            <td>
                <div class="small">Kwitansi ini sah sebagai bukti pembayaran yang tercatat di sistem {{ $company['name'] }}.</div>
            </td>
            <td style="width: 220px;">
                <div class="signature-box">
                    <div>{{ $company['name'] }}</div>
                    <div class="signature-space">
                        @if ($signatureData)
                            <img src="{{ $signatureData }}" alt="Tanda tangan" style="max-height: 56px; max-width: 160px;">
                        @endif
                    </div>
                    <div style="border-top: 1px solid #0f172a; padding-top: 3px;">{{ $company['name'] }}</div>
                </div>
            </td>
        </tr>
    </table>
</body>
</html>
