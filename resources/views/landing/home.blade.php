@extends('landing.layouts.app')

@section('title', ($content['meta']['home_title'] ?? ($companyName ?? 'Ganapatra').' — Sewa Kostum, Seragam & Atribut Paskibra'))
@section('meta_description', $content['meta']['home_description'] ?? 'Ganapatra menyewakan kostum, seragam, dan atribut paskibra untuk sekolah, instansi, dan komunitas.')

@section('content')
    <section class="relative overflow-hidden">
        <div class="pointer-events-none absolute -right-40 -top-40 h-[28rem] w-[28rem] rounded-full bg-gold-400/15 blur-3xl"></div>
        <div class="pointer-events-none absolute -bottom-48 -left-24 h-[28rem] w-[28rem] rounded-full bg-navy-200/40 blur-3xl"></div>

        <div class="relative mx-auto grid max-w-6xl gap-12 px-4 pb-16 pt-12 sm:px-6 lg:grid-cols-[1.05fr_0.95fr] lg:items-center lg:pb-24 lg:pt-20">
            <div>
                <p class="inline-flex items-center gap-2 rounded-full border border-navy-200 bg-white/70 px-3.5 py-1.5 text-[11px] font-semibold uppercase tracking-[0.18em] text-navy-700">
                    <span class="h-1.5 w-1.5 rounded-full bg-gold-500"></span>
                    {{ $content['hero']['badge'] }}
                </p>

                <h1 class="mt-6 max-w-2xl text-4xl font-semibold leading-[1.08] tracking-tight text-navy-950 sm:text-5xl lg:text-[3.4rem]">
                    {{ $content['hero']['title'] }}
                </h1>

                <p class="mt-5 max-w-xl text-base leading-relaxed text-slate-600">
                    {{ $content['hero']['subtitle'] }}
                </p>

                <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                    <a href="{{ route('landing.catalog') }}" class="inline-flex items-center justify-center gap-2 rounded-xl bg-navy-950 px-6 py-3.5 text-sm font-semibold text-white shadow-lg shadow-navy-950/10 transition hover:bg-navy-800">
                        Lihat katalog
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 8l4 4m0 0l-4 4m4-4H3" /></svg>
                    </a>
                    @if (! empty($whatsapp))
                        <a href="https://wa.me/{{ $whatsapp }}?text={{ urlencode('Halo Ganapatra, saya ingin bertanya tentang penyewaan.') }}"
                           target="_blank" rel="noopener"
                           class="inline-flex items-center justify-center gap-2 rounded-xl border border-navy-200 bg-white/80 px-6 py-3.5 text-sm font-semibold text-navy-900 transition hover:border-navy-300 hover:bg-white">
                            <svg class="h-4 w-4 text-emerald-600" viewBox="0 0 24 24" fill="currentColor"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347" /></svg>
                            Konsultasi via WhatsApp
                        </a>
                    @endif
                </div>

                <div class="mt-10 grid max-w-xl gap-3 text-xs text-slate-600 sm:grid-cols-3">
                    @foreach ($content['hero']['highlights'] as $highlight)
                        <div class="flex items-center gap-2 rounded-xl border border-navy-100 bg-white/60 px-3 py-2.5">
                            <span class="h-1.5 w-1.5 rounded-full bg-gold-500"></span> {{ $highlight }}
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="relative mx-auto w-full max-w-md lg:max-w-none">
                <div class="absolute -inset-3 -rotate-2 rounded-[2rem] bg-gold-400/20"></div>

                <div class="relative rounded-[1.75rem] border border-navy-100 bg-white p-5 shadow-[0_35px_80px_-40px_rgba(13,22,38,0.45)] sm:p-6">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="text-[10px] font-semibold uppercase tracking-[0.22em] text-slate-400">Contoh tampilan</p>
                            <h2 class="mt-1 text-lg font-semibold text-navy-950">Ketersediaan</h2>
                        </div>
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-1 text-[10px] font-semibold text-emerald-700">
                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span> Tersedia
                        </span>
                    </div>

                    <div class="mt-5 grid grid-cols-7 gap-1.5 text-center text-[10px] font-medium text-slate-400">
                        @foreach (['S', 'S', 'R', 'K', 'J', 'S', 'M'] as $day)
                            <span>{{ $day }}</span>
                        @endforeach
                    </div>

                    <div class="mt-2 grid grid-cols-7 gap-1.5 text-center text-xs font-semibold">
                        @foreach ([
                            'bg-emerald-50 text-emerald-700', 'bg-emerald-50 text-emerald-700', 'bg-emerald-50 text-emerald-700',
                            'bg-amber-50 text-amber-700', 'bg-amber-50 text-amber-700', 'bg-slate-50 text-slate-300', 'bg-slate-50 text-slate-300',
                            'bg-emerald-50 text-emerald-700', 'bg-emerald-50 text-emerald-700', 'bg-rose-50 text-rose-600', 'bg-rose-50 text-rose-600',
                            'bg-amber-50 text-amber-700', 'bg-emerald-50 text-emerald-700', 'bg-emerald-50 text-emerald-700',
                            'bg-emerald-50 text-emerald-700', 'bg-emerald-50 text-emerald-700', 'bg-emerald-50 text-emerald-700', 'bg-amber-50 text-amber-700',
                            'bg-amber-50 text-amber-700', 'bg-slate-50 text-slate-300', 'bg-slate-50 text-slate-300',
                        ] as $index => $tone)
                            <span class="flex aspect-square items-center justify-center rounded-lg {{ $tone }}">{{ $index + 1 }}</span>
                        @endforeach
                    </div>

                    <div class="mt-4 flex items-center gap-4 border-t border-slate-100 pt-4 text-[10px] text-slate-500">
                        <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-emerald-400"></span> Tersedia</span>
                        <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-amber-400"></span> Terbatas</span>
                        <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-rose-400"></span> Penuh</span>
                    </div>
                </div>

                <div class="relative -mt-5 ml-6 mr-10 rounded-2xl border border-navy-100 bg-navy-950 px-5 py-4 text-white shadow-xl sm:ml-12">
                    <div class="flex items-center justify-between gap-4">
                        <div>
                            <p class="text-[10px] uppercase tracking-[0.2em] text-navy-300">Mulai dari</p>
                            @if ($lowestPrice > 0)
                                <p class="mt-1 text-lg font-semibold">{{ rupiah($lowestPrice) }} <span class="text-xs font-normal text-navy-300">{{ ($pricingMode ?? 'per_package') === 'per_day' ? '/ hari' : '/ paket' }}</span></p>
                            @else
                                <p class="mt-1 text-lg font-semibold">Hubungi kami</p>
                            @endif
                        </div>
                        <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-white/10 text-gold-400">
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" /></svg>
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section id="layanan" class="border-y border-navy-100 bg-white/60">
        <div class="mx-auto max-w-6xl px-4 py-16 sm:px-6 lg:py-20">
            <div class="max-w-2xl">
                <p class="text-[11px] font-semibold uppercase tracking-[0.24em] text-gold-600">Layanan</p>
                <h2 class="mt-3 text-3xl font-semibold tracking-tight text-navy-950 sm:text-4xl">Satu tempat untuk kebutuhan tampil.</h2>
                <p class="mt-3 text-sm leading-relaxed text-slate-600">Pilih kategori yang sesuai. Setiap item memiliki ukuran, stok, dan tarif sewa harian yang jelas.</p>
            </div>

            <div class="mt-10 grid gap-5 md:grid-cols-3">
                @foreach ($content['services'] as $service)
                    <article class="group rounded-2xl border border-navy-100 bg-white p-6 transition hover:-translate-y-0.5 hover:border-gold-300 hover:shadow-lg hover:shadow-navy-950/5">
                        <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-navy-950 text-gold-400">
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $service['icon'] ?? 'M4 6h16M4 12h16M4 18h16' }}" /></svg>
                        </span>
                        <h3 class="mt-5 text-lg font-semibold text-navy-950">{{ $service['title'] }}</h3>
                        <p class="mt-2 text-sm leading-relaxed text-slate-600">{{ $service['description'] }}</p>
                        <a href="{{ route('landing.catalog', ['category' => $service['category_slug'] ?? $service['type']]) }}" class="mt-4 inline-flex items-center gap-1.5 text-sm font-semibold text-navy-900 hover:text-gold-600">
                            Lihat koleksi
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 8l4 4m0 0l-4 4m4-4H3" /></svg>
                        </a>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    <section id="katalog" class="mx-auto max-w-6xl px-4 py-16 sm:px-6 lg:py-20">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div class="max-w-2xl">
                <p class="text-[11px] font-semibold uppercase tracking-[0.24em] text-gold-600">Katalog online</p>
                <h2 class="mt-3 text-3xl font-semibold tracking-tight text-navy-950 sm:text-4xl">Cek ketersediaan dan ajukan sewa.</h2>
                <p class="mt-3 text-sm leading-relaxed text-slate-600">Lihat kalender ketersediaan tiap produk, pilih ukuran, dan kirim ajuan sewa langsung dari halaman produk.</p>
            </div>
            <a href="{{ route('landing.catalog') }}" class="inline-flex shrink-0 items-center justify-center gap-2 rounded-xl bg-navy-950 px-5 py-3 text-sm font-semibold text-white transition hover:bg-navy-800">
                Semua katalog
            </a>
        </div>

        @if ($products->isNotEmpty())
            <div class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($products as $product)
                    @include('landing.partials.product-card', ['product' => $product])
                @endforeach
            </div>
        @else
            <div class="mt-10 overflow-hidden rounded-3xl bg-navy-950 text-white">
                <div class="grid gap-8 p-7 sm:p-10 lg:grid-cols-[1fr_auto] lg:items-center">
                    <div class="max-w-2xl">
                        <p class="text-[11px] font-semibold uppercase tracking-[0.24em] text-gold-400">Katalog</p>
                        <h2 class="mt-3 text-2xl font-semibold sm:text-3xl">Katalog sedang disiapkan.</h2>
                        <p class="mt-3 text-sm leading-relaxed text-navy-200">
                            Sementara itu, tim kami siap membantu mengecek stok, ukuran, dan jadwal sewa secara langsung.
                        </p>
                    </div>
                    @if (! empty($whatsapp))
                        <a href="https://wa.me/{{ $whatsapp }}?text={{ urlencode('Halo Ganapatra, saya ingin cek ketersediaan dan katalog sewa.') }}"
                           target="_blank" rel="noopener"
                           class="inline-flex items-center justify-center gap-2 rounded-xl bg-gold-400 px-5 py-3 text-sm font-semibold text-navy-950 transition hover:bg-gold-300">
                            Tanya ketersediaan
                        </a>
                    @endif
                </div>
            </div>
        @endif
    </section>

    <section id="tentang" class="border-y border-navy-100 bg-white/60">
        <div class="mx-auto grid max-w-6xl gap-10 px-4 py-16 sm:px-6 lg:grid-cols-[1.05fr_0.95fr] lg:items-center lg:py-20">
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-[0.24em] text-gold-600">{{ $content['about']['eyebrow'] }}</p>
                <h2 class="mt-3 text-3xl font-semibold tracking-tight text-navy-950 sm:text-4xl">{{ $content['about']['title'] }}</h2>
                <p class="mt-4 text-sm leading-relaxed text-slate-600">{{ $content['about']['body'] }}</p>
            </div>
            <div class="space-y-3">
                @foreach ($content['about']['points'] as $point)
                    <div class="flex gap-4 rounded-2xl border border-navy-100 bg-white p-5">
                        <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-navy-950 text-gold-400">
                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7" /></svg>
                        </span>
                        <div>
                            <h3 class="text-sm font-semibold text-navy-950">{{ $point['title'] }}</h3>
                            <p class="mt-1 text-sm leading-relaxed text-slate-600">{{ $point['description'] }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    @if (! empty($content['gallery']))
        <section id="galeri" class="mx-auto max-w-6xl px-4 py-16 sm:px-6 lg:py-20">
            <div class="max-w-2xl">
                <p class="text-[11px] font-semibold uppercase tracking-[0.24em] text-gold-600">Galeri</p>
                <h2 class="mt-3 text-3xl font-semibold tracking-tight text-navy-950 sm:text-4xl">Sekilas koleksi kami.</h2>
            </div>
            <div class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($content['gallery'] as $item)
                    <figure class="overflow-hidden rounded-2xl border border-navy-100 bg-white">
                        @if (! empty($item['url']))
                            <img src="{{ $item['url'] }}" alt="{{ $item['title'] ?: 'Galeri Ganapatra' }}" loading="lazy" class="aspect-[4/3] w-full object-cover">
                        @else
                            <div class="flex aspect-[4/3] w-full flex-col items-center justify-center gap-2 bg-gradient-to-br from-navy-900 via-navy-800 to-navy-950 text-center text-white">
                                <span class="flex h-10 w-10 items-center justify-center rounded-2xl bg-gold-400 text-sm font-bold text-navy-950">G</span>
                                <span class="text-xs font-semibold uppercase tracking-[0.18em] text-gold-300">Ganapatra</span>
                            </div>
                        @endif
                        <figcaption class="p-4">
                            <p class="text-sm font-semibold text-navy-950">{{ $item['title'] ?? '' }}</p>
                            <p class="mt-1 text-xs text-slate-500">{{ $item['subtitle'] ?? '' }}</p>
                        </figcaption>
                    </figure>
                @endforeach
            </div>
        </section>
    @endif

    @if (! empty($content['testimonials']))
        <section class="border-y border-navy-100 bg-white/60">
            <div class="mx-auto max-w-6xl px-4 py-16 sm:px-6 lg:py-20">
                <div class="max-w-2xl">
                    <p class="text-[11px] font-semibold uppercase tracking-[0.24em] text-gold-600">Testimoni</p>
                    <h2 class="mt-3 text-3xl font-semibold tracking-tight text-navy-950 sm:text-4xl">Dipercaya untuk hari penting.</h2>
                </div>
                <div class="mt-10 grid gap-5 md:grid-cols-3">
                    @foreach ($content['testimonials'] as $testimonial)
                        <blockquote class="flex h-full flex-col rounded-2xl border border-navy-100 bg-white p-6">
                            <p class="flex-1 text-sm leading-relaxed text-slate-600">“{{ $testimonial['quote'] ?? '' }}”</p>
                            <footer class="mt-5 border-t border-slate-100 pt-4">
                                <p class="text-sm font-semibold text-navy-950">{{ $testimonial['name'] ?? '' }}</p>
                                <p class="text-xs text-slate-500">{{ $testimonial['role'] ?? '' }}</p>
                            </footer>
                        </blockquote>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    <section id="cara-sewa" class="mx-auto max-w-6xl px-4 py-16 sm:px-6 lg:py-20">
        <div class="max-w-2xl">
            <p class="text-[11px] font-semibold uppercase tracking-[0.24em] text-gold-600">Cara sewa</p>
            <h2 class="mt-3 text-3xl font-semibold tracking-tight text-navy-950 sm:text-4xl">Empat langkah, beres.</h2>
        </div>

        <div class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($content['steps'] as $step)
                <div class="rounded-2xl border border-navy-100 bg-white p-6">
                    <p class="text-xs font-semibold tracking-[0.2em] text-gold-600">{{ $step['step'] }}</p>
                    <h3 class="mt-4 text-base font-semibold text-navy-950">{{ $step['title'] }}</h3>
                    <p class="mt-2 text-sm leading-relaxed text-slate-600">{{ $step['description'] }}</p>
                </div>
            @endforeach
        </div>
    </section>

    @if (! empty($content['faq']))
        <section class="border-y border-navy-100 bg-white/60">
            <div class="mx-auto max-w-4xl px-4 py-16 sm:px-6 lg:py-20">
                <div class="max-w-2xl">
                    <p class="text-[11px] font-semibold uppercase tracking-[0.24em] text-gold-600">FAQ</p>
                    <h2 class="mt-3 text-3xl font-semibold tracking-tight text-navy-950 sm:text-4xl">Pertanyaan yang sering diajukan.</h2>
                </div>
                <div class="mt-10 space-y-3">
                    @foreach ($content['faq'] as $faq)
                        <details class="group rounded-2xl border border-navy-100 bg-white p-5 open:border-gold-300">
                            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 text-sm font-semibold text-navy-950">
                                <span>{{ $faq['question'] ?? '' }}</span>
                                <span class="text-gold-600 transition group-open:rotate-45">+</span>
                            </summary>
                            <p class="mt-3 text-sm leading-relaxed text-slate-600">{{ $faq['answer'] ?? '' }}</p>
                        </details>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    <section id="kontak" class="mx-auto max-w-6xl px-4 py-16 sm:px-6 lg:py-20">
        <div class="grid gap-8 lg:grid-cols-[0.9fr_1.1fr]">
            <div class="rounded-3xl border border-navy-100 bg-white p-7 shadow-sm sm:p-10">
                <p class="text-[11px] font-semibold uppercase tracking-[0.24em] text-gold-600">Kontak</p>
                <h2 class="mt-3 text-2xl font-semibold tracking-tight text-navy-950 sm:text-3xl">Butuh kombinasi atribut untuk tim atau sekolah?</h2>
                <p class="mt-3 text-sm leading-relaxed text-slate-600">Ceritakan kebutuhan Anda. Tim Ganapatra akan membantu menyusun paket dan mengecek ketersediaan.</p>

                <dl class="mt-6 space-y-3 text-sm">
                    @if (! empty($address))
                        <div class="flex gap-3">
                            <dt class="w-20 shrink-0 text-slate-400">Alamat</dt>
                            <dd class="text-slate-700">{{ $address }}</dd>
                        </div>
                    @endif
                    @if (! empty($phone))
                        <div class="flex gap-3">
                            <dt class="w-20 shrink-0 text-slate-400">Telepon</dt>
                            <dd class="text-slate-700">{{ $phone }}</dd>
                        </div>
                    @endif
                    @if (! empty($whatsapp))
                        <div class="flex gap-3">
                            <dt class="w-20 shrink-0 text-slate-400">WhatsApp</dt>
                            <dd class="text-slate-700">+{{ $whatsapp }}</dd>
                        </div>
                    @endif
                    @if (! empty($email))
                        <div class="flex gap-3">
                            <dt class="w-20 shrink-0 text-slate-400">Email</dt>
                            <dd class="text-slate-700">{{ $email }}</dd>
                        </div>
                    @endif
                </dl>

                <div class="mt-7 flex flex-col gap-3 sm:flex-row">
                    @if (! empty($whatsapp))
                        <a href="https://wa.me/{{ $whatsapp }}?text={{ urlencode('Halo Ganapatra, saya ingin konsultasi kebutuhan sewa.') }}"
                           target="_blank" rel="noopener"
                           class="inline-flex items-center justify-center gap-2 rounded-xl bg-navy-950 px-6 py-3.5 text-sm font-semibold text-white transition hover:bg-navy-800">
                            Mulai konsultasi
                        </a>
                    @endif
                    @if (! empty($email))
                        <a href="mailto:{{ $email }}"
                           class="inline-flex items-center justify-center gap-2 rounded-xl border border-navy-200 px-6 py-3.5 text-sm font-semibold text-navy-900 transition hover:bg-navy-50">
                            Kirim email
                        </a>
                    @endif
                </div>
            </div>

            <div class="min-h-[20rem] overflow-hidden rounded-3xl border border-navy-100 bg-navy-100">
                @if (! empty($content['map_embed_url']))
                    <iframe src="{{ $content['map_embed_url'] }}" title="Lokasi Ganapatra" loading="lazy" referrerpolicy="no-referrer-when-downgrade"
                            class="h-full min-h-[20rem] w-full border-0"></iframe>
                @else
                    <div class="flex h-full min-h-[20rem] items-center justify-center p-8 text-center text-sm text-navy-600">
                        Peta lokasi akan tampil di sini setelah alamat usaha diatur.
                    </div>
                @endif
            </div>
        </div>
    </section>
@endsection
