@php
    $thumbnail = $product->thumbnailThumbUrl();
    $categoryName = $product->category?->name ?? 'Katalog';
    $totalStock = (int) ($product->total_stock ?? $product->variants->where('is_active', true)->sum('stock_total'));
@endphp

<article class="group flex flex-col overflow-hidden rounded-2xl border border-navy-100 bg-white transition hover:-translate-y-0.5 hover:border-gold-300 hover:shadow-lg hover:shadow-navy-950/5">
    <a href="{{ route('landing.product', $product->slug) }}" class="block aspect-[4/3] overflow-hidden bg-navy-50">
        @if ($thumbnail)
            <img src="{{ $thumbnail }}" alt="{{ $product->name }}" loading="lazy"
                 class="h-full w-full object-cover transition duration-300 group-hover:scale-[1.02]">
        @else
            <div class="flex h-full w-full flex-col items-center justify-center gap-2 bg-gradient-to-br from-navy-100 to-cream text-navy-500">
                <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-navy-950 text-sm font-bold text-gold-400">G</span>
                <span class="text-[10px] font-semibold uppercase tracking-[0.2em]">Ganapatra</span>
            </div>
        @endif
    </a>

    <div class="flex flex-1 flex-col p-5">
        <p class="text-[10px] font-semibold uppercase tracking-[0.2em] text-gold-600">{{ $categoryName }}</p>
        <h3 class="mt-2 text-base font-semibold leading-snug text-navy-950">
            <a href="{{ route('landing.product', $product->slug) }}" class="hover:text-navy-700">{{ $product->name }}</a>
        </h3>
        <p class="mt-2 line-clamp-2 text-sm leading-relaxed text-slate-500">
            {{ \Illuminate\Support\Str::limit($product->description ?: 'Tersedia untuk disewa harian.', 96) }}
        </p>

        <div class="mt-4 flex items-end justify-between gap-3 border-t border-slate-100 pt-4">
            <div>
                <p class="text-[10px] uppercase tracking-[0.16em] text-slate-400">Mulai</p>
                <p class="text-base font-semibold text-navy-950">{{ rupiah($product->price_per_day) }}<span class="text-xs font-normal text-slate-400"> {{ ($pricingMode ?? 'per_package') === 'per_day' ? '/ hari' : '/ paket' }}</span></p>
            </div>
            <div class="text-right">
                @if (($dateFilterApplied ?? false))
                    <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-1 text-[10px] font-semibold text-emerald-700">
                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span> Tersedia
                    </span>
                @else
                    <p class="text-[11px] text-slate-400">Stok {{ $totalStock }}</p>
                @endif
            </div>
        </div>

        <a href="{{ route('landing.product', $product->slug) }}"
           class="mt-4 inline-flex items-center justify-center gap-2 rounded-xl bg-navy-950 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-navy-800">
            Lihat &amp; ajukan sewa
        </a>
    </div>
</article>
