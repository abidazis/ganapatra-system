<x-guest-layout>
    <div class="mb-7">
        <p class="text-[11px] font-semibold uppercase tracking-[0.26em] text-gold-600">Pemulihan akun</p>
        <h2 class="mt-2 text-2xl font-semibold text-navy-950">Lupa password?</h2>
        <p class="mt-2 text-sm leading-relaxed text-slate-500">Masukkan email akun Anda. Kami akan mengirim tautan untuk membuat password baru.</p>
    </div>

    <x-auth-session-status class="mb-5" :status="session('status')" />

    <form method="POST" action="{{ route('password.email') }}" class="space-y-5">
        @csrf

        <div>
            <x-input-label for="email" value="Email" />
            <x-text-input id="email" class="mt-1.5 block w-full" type="email" name="email" :value="old('email')" required autofocus placeholder="nama@ganapatra.id" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div class="flex items-center justify-between gap-4 pt-1">
            <a href="{{ route('login') }}" class="text-sm font-medium text-navy-600 hover:text-navy-900">Kembali ke login</a>
            <x-primary-button>Kirim tautan reset</x-primary-button>
        </div>
    </form>
</x-guest-layout>
