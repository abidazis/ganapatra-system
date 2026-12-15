<x-guest-layout>
    <div class="mb-7">
        <p class="text-[11px] font-semibold uppercase tracking-[0.26em] text-gold-600">Area aman</p>
        <h2 class="mt-2 text-2xl font-semibold text-navy-950">Konfirmasi password</h2>
        <p class="mt-2 text-sm leading-relaxed text-slate-500">Masukkan password Anda untuk melanjutkan ke area yang dilindungi.</p>
    </div>

    <form method="POST" action="{{ route('password.confirm') }}" class="space-y-5">
        @csrf

        <div>
            <x-input-label for="password" value="Password" />
            <x-text-input id="password" class="mt-1.5 block w-full" type="password" name="password" required autocomplete="current-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div class="flex items-center justify-end pt-1">
            <x-primary-button>Konfirmasi</x-primary-button>
        </div>
    </form>
</x-guest-layout>
