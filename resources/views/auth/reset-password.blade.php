<x-guest-layout>
    <div class="mb-7">
        <p class="text-[11px] font-semibold uppercase tracking-[0.26em] text-gold-600">Pemulihan akun</p>
        <h2 class="mt-2 text-2xl font-semibold text-navy-950">Buat password baru</h2>
        <p class="mt-2 text-sm leading-relaxed text-slate-500">Minimal 10 karakter. Gunakan kombinasi yang mudah Anda ingat namun sulit ditebak.</p>
    </div>

    <form method="POST" action="{{ route('password.store') }}" class="space-y-5">
        @csrf

        <input type="hidden" name="token" value="{{ $request->route('token') }}">

        <div>
            <x-input-label for="email" value="Email" />
            <x-text-input id="email" class="mt-1.5 block w-full" type="email" name="email" :value="old('email', $request->email)" required autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="password" value="Password baru" />
            <x-text-input id="password" class="mt-1.5 block w-full" type="password" name="password" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="password_confirmation" value="Konfirmasi password baru" />
            <x-text-input id="password_confirmation" class="mt-1.5 block w-full" type="password" name="password_confirmation" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
        </div>

        <div class="flex items-center justify-end pt-1">
            <x-primary-button>Simpan password baru</x-primary-button>
        </div>
    </form>
</x-guest-layout>
