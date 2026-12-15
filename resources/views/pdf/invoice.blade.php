@php
    $isPerDay = ($rental->pricing_mode ?? 'per_package') === 'per_day';
    $stampColor = match ($statusStamp) {
        'LUNAS' => '#047857',
        'BATAL' => '#b91c1c',
        default => '#b45309',
    };
    $dpMinAmount = (int) ceil($total * $dpMinPercent / 100);
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Invoice {{ $invoice->number }}</title>
    <style>
        @page { margin: 28px 34px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #1e293b; line-height: 1.45; }
        .header { width: 100%; border-bottom: 2px solid #0f172a; padding-bottom: 10px; margin-bottom: 14px; }
        .header td { vertical-align: top; }
        .company-name { font-size: 17px; font-weight: bold; color: #0f172a; }
        .muted { color: #64748b; }
        .title { text-align: right; font-size: 20px; font-weight: bold; letter-spacing: 2px; color: #0f172a; }
        .meta { text-align: right; font-size: 10px; color: #475569; margin-top: 4px; }
        .stamp { display: inline-block; margin-top: 8px; padding: 4px 12px; border: 2px solid {{ $stampColor }}; color: {{ $stampColor }}; font-weight: bold; font-size: 12px; letter-spacing: 1px; border-radius: 4px; }
        .section { width: 100%; margin-bottom: 12px; }
        .section td { vertical-align: top; }
        .box { border: 1px solid #e2e8f0; border-radius: 6px; padding: 8px 10px; }
        .box-title { font-size: 9px; text-transform: uppercase; letter-spacing: 1px; color: #64748b; margin-bottom: 4px; font-weight: bold; }
        table.items { width: 100%; border-collapse: collapse; margin-top: 8px; }
        table.items th { background: #0f172a; color: #ffffff; font-size: 9px; text-transform: uppercase; letter-spacing: 0.5px; padding: 6px 6px; text-align: left; }
        table.items td { border-bottom: 1px solid #e2e8f0; padding: 6px 6px; vertical-align: top; }
        .right { text-align: right; }
        .center { text-align: center; }
        table.totals { width: 46%; margin-left: 54%; border-collapse: collapse; margin-top: 8px; }
        table.totals td { padding: 4px 6px; }
        table.totals .grand td { border-top: 1px solid #0f172a; font-weight: bold; font-size: 12px; padding-top: 6px; }
        .deposit-note { margin-top: 10px; border: 1px dashed #cbd5e1; background: #f8fafc; padding: 8px 10px; border-radius: 6px; }
        .small { font-size: 9px; color: #64748b; }
        .signature { width: 100%; margin-top: 26px; }
        .signature td { vertical-align: top; }
        .signature-box { width: 190px; text-align: center; }
        .signature-space { height: 58px; }
        .watermark { position: fixed; top: 42%; left: 0; right: 0; text-align: center; font-size: 86px; font-weight: bold; color: #fecaca; letter-spacing: 10px; }
        .badge-bank { margin-top: 2px; }
    </style>
</head>
<body>
    @if ($invoice->status === \App\Enums\InvoiceStatus::Void)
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
                <div class="title">INVOICE</div>
                <div class="meta"><strong>{{ $invoice->number }}</strong></div>
                <div class="meta">Terbit: {{ $invoice->issue_date?->translatedFormat('d M Y') }}</div>
                <div class="meta">Jatuh tempo: {{ $invoice->due_date?->translatedFormat('d M Y') }}</div>
                <div class="stamp">{{ $statusStamp }}</div>
            </td>
        </tr>
    </table>

    <table class="section">
        <tr>
            <td style="width: 50%; padding-right: 8px;">
                <div class="box">
                    <div class="box-title">Ditagihkan kepada</div>
                    <div style="font-weight: bold; font-size: 11px;">{{ $rental->customer?->name ?? '-' }}</div>
                    @if ($rental->customer?->institution)
                        <div>{{ $rental->customer->institution }}</div>
                    @endif
                    @if ($rental->customer?->phone)
                        <div>{{ $rental->customer->phone }}</div>
                    @endif
                    @if ($rental->customer?->email)
                        <div>{{ $rental->customer->email }}</div>
                    @endif
                    @if ($rental->customer?->address)
                        <div class="muted">{{ $rental->customer->address }}</div>
                    @endif
                </div>
            </td>
            <td style="width: 50%; padding-left: 8px;">
                <div class="box">
                    <div class="box-title">Data sewa</div>
                    <div><strong>Kode sewa:</strong> {{ $rental->code }}</div>
                    <div><strong>Tanggal acara:</strong> {{ $rental->event_start_date?->translatedFormat('d M Y') }} — {{ $rental->event_end_date?->translatedFormat('d M Y') }}</div>
                    <div><strong>Tanggal kirim:</strong> {{ $rental->start_date?->translatedFormat('d M Y') }}</div>
                    <div><strong>Batas kembali:</strong> {{ $rental->end_date?->translatedFormat('d M Y') }}</div>
                </div>
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th style="width: 5%;">No</th>
                <th style="width: 34%;">Produk / Varian</th>
                <th style="width: 14%;">SKU</th>
                <th style="width: 7%;" class="center">Qty</th>
                <th style="width: 15%;" class="right">{{ $isPerDay ? 'Harga / Hari' : 'Harga Paket' }}</th>
                <th style="width: 10%;" class="center">{{ $isPerDay ? 'Hari' : 'Tipe' }}</th>
                <th style="width: 15%;" class="right">Subtotal</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rental->items as $index => $item)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>
                        <strong>{{ $item->variant?->product?->name ?? '-' }}</strong>
                        @php
                            $variantLabel = collect([$item->variant?->size, $item->variant?->color])->filter()->implode(' / ');
                        @endphp
                        @if ($variantLabel !== '')
                            <div class="small">{{ $variantLabel }}</div>
                        @endif
                    </td>
                    <td class="small">{{ $item->variant?->sku ?? '-' }}</td>
                    <td class="center">{{ $item->qty }}</td>
                    <td class="right">{{ rupiah($item->price_per_day) }}</td>
                    <td class="center">{{ $isPerDay ? $item->days.' hari' : 'Paket' }}</td>
                    <td class="right">{{ rupiah($item->line_total) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="center muted" style="padding: 14px;">Tidak ada item.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <table class="totals">
        <tr>
            <td class="muted">Subtotal</td>
            <td class="right">{{ rupiah($rental->subtotal) }}</td>
        </tr>
        <tr>
            <td class="muted">Diskon</td>
            <td class="right">- {{ rupiah($rental->discount) }}</td>
        </tr>
        @if ((int) $rental->penalty_total > 0)
            <tr>
                <td class="muted">Denda</td>
                <td class="right">{{ rupiah($rental->penalty_total) }}</td>
            </tr>
        @endif
        <tr class="grand">
            <td>Total</td>
            <td class="right">{{ rupiah($total) }}</td>
        </tr>
        <tr>
            <td class="muted">Sudah dibayar</td>
            <td class="right">{{ rupiah($paid) }}</td>
        </tr>
        <tr>
            <td style="font-weight: bold;">Sisa tagihan</td>
            <td class="right" style="font-weight: bold;">{{ rupiah($remaining) }}</td>
        </tr>
    </table>

    <div class="deposit-note">
        <strong>Informasi deposit (uang jaminan):</strong> {{ rupiah($rental->deposit) }} — dikembalikan setelah barang kembali.
        Deposit tidak termasuk dalam total invoice ini.
    </div>

    <div class="deposit-note">
        <strong>Ketentuan pembayaran:</strong> DP minimum {{ $dpMinPercent }}% dari total = {{ rupiah($dpMinAmount) }}.
        @if ($paid < $dpMinAmount)
            Pembayaran saat ini belum mencapai DP minimum.
        @endif
        @if ($isOverdue)
            <span style="color: #b91c1c; font-weight: bold;">Invoice telah melewati jatuh tempo.</span>
        @endif
    </div>

    <table class="section" style="margin-top: 12px;">
        <tr>
            <td style="width: 55%; padding-right: 8px;">
                <div class="box">
                    <div class="box-title">Rekening pembayaran</div>
                    @forelse ($bankAccounts as $bank)
                        <div class="badge-bank">
                            <strong>{{ $bank['bank_name'] ?: 'Rekening' }}</strong>
                            {{ $bank['account_number'] }}
                            @if ($bank['account_name'] !== '')
                                <span class="muted">a.n. {{ $bank['account_name'] }}</span>
                            @endif
                        </div>
                    @empty
                        <div class="muted">Rekening pembayaran belum diatur. Hubungi admin {{ $company['name'] }}.</div>
                    @endforelse
                </div>
            </td>
            <td style="width: 45%; padding-left: 8px;">
                <div class="signature-box" style="float: right;">
                    <div>{{ $company['name'] }}</div>
                    <div class="signature-space">
                        @if ($signatureData)
                            <img src="{{ $signatureData }}" alt="Tanda tangan" style="max-height: 54px; max-width: 150px;">
                        @endif
                    </div>
                    <div style="border-top: 1px solid #0f172a; padding-top: 3px;">{{ $company['name'] }}</div>
                </div>
            </td>
        </tr>
    </table>

    <div class="small" style="margin-top: 14px;">
        Dokumen ini diterbitkan secara otomatis oleh sistem {{ $company['name'] }}.
    </div>
</body>
</html>
