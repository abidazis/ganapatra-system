@extends('admin.layouts.app')

@section('title', 'Jadwal Sewa')
@section('eyebrow', 'Operasional')

@section('content')
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h2 class="text-xl font-semibold text-navy-950">Jadwal sewa</h2>
            <p class="mt-1 text-sm text-slate-500">Kalender masa sewa dan daftar jadwal. Informasi pada halaman ini dibatasi tanpa data pelanggan dan nominal.</p>
        </div>
        <div class="flex flex-wrap gap-3 text-[11px] text-slate-500">
            @foreach ([
                ['draft', 'Draft', 'bg-slate-300'],
                ['booked', 'Dipesan', 'bg-sky-400'],
                ['picked_up', 'Dikirim/Diserahkan', 'bg-amber-400'],
                ['returned', 'Dikembalikan', 'bg-emerald-400'],
                ['completed', 'Selesai', 'bg-emerald-600'],
                ['cancelled', 'Dibatalkan', 'bg-rose-400'],
            ] as [$key, $label, $dot])
                <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full {{ $dot }}"></span>{{ $label }}</span>
            @endforeach
        </div>
    </div>

    <form method="GET" action="{{ route('admin.schedule.index') }}" class="mt-6 grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-5">
        <div>
            <label for="month" class="block text-[11px] font-medium text-slate-500">Bulan</label>
            <input id="month" type="month" name="month" value="{{ $filters['month'] }}" class="mt-1 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
        </div>
        <div>
            <label for="status" class="block text-[11px] font-medium text-slate-500">Status</label>
            <select id="status" name="status" class="mt-1 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                <option value="">Semua status</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status->value }}" @selected($filters['status'] === $status->value)>{{ $status->label() }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="category_id" class="block text-[11px] font-medium text-slate-500">Kategori</label>
            <select id="category_id" name="category_id" class="mt-1 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                <option value="">Semua kategori</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected((string) $filters['category_id'] === (string) $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="flex items-end gap-2 lg:col-span-2">
            <button type="submit" class="rounded-xl bg-navy-950 px-4 py-2.5 text-sm font-semibold text-white hover:bg-navy-800">Tampilkan</button>
            <a href="{{ route('admin.schedule.index') }}" class="rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-50">Reset</a>
        </div>
    </form>

    @if ($schedule['tasks'] !== [])
        <section class="mt-6 rounded-2xl border border-amber-200 bg-amber-50/70 p-5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 class="text-sm font-semibold text-navy-950">Tugas minggu ini</h3>
                    <p class="mt-0.5 text-xs text-slate-600">Kirim dan kembali dalam 7 hari ke depan untuk penyiap.</p>
                </div>
                <span class="rounded-full bg-white px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wide text-amber-700">{{ count($schedule['tasks']) }} tugas</span>
            </div>
            <ul class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($schedule['tasks'] as $task)
                    <li class="rounded-xl border border-amber-200 bg-white p-4 text-sm">
                        <div class="flex items-center justify-between gap-2">
                            <span class="inline-flex rounded-full px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide {{ $task['type'] === 'kirim' ? 'bg-sky-50 text-sky-700' : 'bg-emerald-50 text-emerald-700' }}">{{ $task['type_label'] }}</span>
                            <span class="text-xs text-slate-500">{{ \Carbon\Carbon::parse($task['date'])->translatedFormat('d M Y') }}</span>
                        </div>
                        <a href="{{ route('admin.schedule.show', $task['id']) }}" class="mt-2 block font-mono text-xs font-semibold text-navy-950 hover:underline">{{ $task['code'] }}</a>
                        <p class="mt-1 text-xs text-slate-600">
                            @foreach ($task['items'] as $item)
                                {{ $item['product_name'] }} ({{ $item['variant'] }}) × {{ $item['qty'] }}@if (! $loop->last), @endif
                            @endforeach
                        </p>
                        <p class="mt-1 text-[11px] text-slate-500">Penyiap: {{ $task['preparers'] !== [] ? implode(', ', $task['preparers']) : '-' }}</p>
                        @if ($task['overdue'])
                            <p class="mt-1 text-[11px] font-semibold text-rose-600">Terlambat {{ $task['overdue_days'] }} hari</p>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="mt-6 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm" x-data="scheduleCalendar(@js(['month' => $month, 'rentals' => $schedule['rentals'], 'showUrlBase' => $scheduleShowUrlBase]))">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h3 class="text-sm font-semibold text-navy-950">Kalender bulanan</h3>
                <p class="mt-0.5 text-xs text-slate-500">K = Kirim, A = Acara (tebal), B = Batas kembali. Warna pucat menunjukkan masa sewa.</p>
            </div>
            <p class="text-sm font-semibold text-navy-950" x-text="monthLabel()"></p>
        </div>

        <div class="mt-4 grid grid-cols-7 gap-1.5 text-center text-[10px] font-semibold uppercase tracking-wide text-slate-400">
            @foreach (['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as $dayLabel)
                <span>{{ $dayLabel }}</span>
            @endforeach
        </div>

        <div class="mt-1.5 grid grid-cols-7 gap-1.5">
            <template x-for="(cell, index) in cells()" :key="index">
                <div>
                    <template x-if="cell">
                        <div class="min-h-24 rounded-xl border border-slate-100 bg-slate-50/40 p-1.5">
                            <p class="text-[10px] font-semibold text-slate-500" x-text="cell.dayNumber"></p>
                            <div class="mt-1 space-y-1">
                                <template x-for="entry in cell.entries.slice(0, 3)" :key="entry.rental.id">
                                    <a :href="`${showUrlBase}/${entry.rental.id}`" class="block rounded-md border px-1 py-0.5 text-[9px] leading-tight hover:ring-1 hover:ring-navy-900/20"
                                       :class="[statusColor(entry.rental.status), entry.isEvent ? 'font-bold ring-1 ring-navy-900/30' : '']"
                                       :title="entry.title">
                                        <div class="truncate font-mono" x-text="entry.rental.code"></div>
                                        <div class="flex items-center gap-0.5">
                                            <span x-show="entry.isSend" class="rounded bg-white/80 px-0.5">K</span>
                                            <span x-show="entry.isEvent" class="rounded bg-white/80 px-0.5 font-bold">A</span>
                                            <span x-show="entry.isReturn" class="rounded bg-white/80 px-0.5">B</span>
                                        </div>
                                    </a>
                                </template>
                                <p x-show="cell.entries.length > 3" class="text-[9px] text-slate-400" x-text="`+${cell.entries.length - 3} lagi`"></p>
                            </div>
                        </div>
                    </template>
                    <template x-if="!cell">
                        <div class="min-h-24 rounded-xl"></div>
                    </template>
                </div>
            </template>
        </div>
    </section>

    <section class="mt-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 px-5 py-4">
            <h3 class="text-sm font-semibold text-navy-950">Daftar jadwal {{ \Carbon\Carbon::createFromFormat('!Y-m', $month)->translatedFormat('F Y') }}</h3>
            <p class="mt-0.5 text-xs text-slate-500">{{ count($schedule['rentals']) }} sewa pada periode ini.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-sm">
                <thead class="bg-slate-50 text-left text-[10px] font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Kode</th>
                        <th class="px-4 py-3">Produk & qty</th>
                        <th class="px-4 py-3">Kirim</th>
                        <th class="px-4 py-3">Acara</th>
                        <th class="px-4 py-3">Batas kembali</th>
                        <th class="px-4 py-3">Referrer</th>
                        <th class="px-4 py-3">Penyiap</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-5 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($schedule['rentals'] as $item)
                        <tr class="hover:bg-slate-50/60">
                            <td class="px-5 py-3 font-mono text-xs font-semibold text-navy-950">{{ $item['code'] }}</td>
                            <td class="px-4 py-3 text-xs text-slate-600">
                                @foreach ($item['items'] as $line)
                                    <div>{{ $line['product_name'] }} ({{ $line['variant'] }}) × {{ $line['qty'] }}</div>
                                @endforeach
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-600">{{ \Carbon\Carbon::parse($item['start_date'])->translatedFormat('d M Y') }}</td>
                            <td class="px-4 py-3 text-xs text-slate-600">
                                <strong>{{ \Carbon\Carbon::parse($item['event_start_date'])->translatedFormat('d M Y') }}</strong>
                                — <strong>{{ \Carbon\Carbon::parse($item['event_end_date'])->translatedFormat('d M Y') }}</strong>
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-600">{{ \Carbon\Carbon::parse($item['end_date'])->translatedFormat('d M Y') }}</td>
                            <td class="px-4 py-3 text-xs text-slate-600">{{ $item['referrer'] ?? '-' }}</td>
                            <td class="px-4 py-3 text-xs text-slate-600">{{ $item['preparers'] !== [] ? implode(', ', $item['preparers']) : '-' }}</td>
                            <td class="px-4 py-3 text-xs text-slate-600">{{ $item['status_label'] }}</td>
                            <td class="px-5 py-3 text-right">
                                <a href="{{ route('admin.schedule.show', $item['id']) }}" class="text-xs font-semibold text-navy-700 hover:text-navy-950">Detail</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-5 py-8 text-center text-sm text-slate-400">Tidak ada jadwal pada periode ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
