<x-guest-layout>
    <div class="mb-7">
        <p class="text-[11px] font-semibold uppercase tracking-[0.26em] text-gold-600">Selamat datang</p>
        <h2 class="mt-2 text-2xl font-semibold text-navy-950">Masuk ke akun Anda</h2>
        <p class="mt-2 text-sm leading-relaxed text-slate-500">Gunakan email dan password yang diberikan oleh owner.</p>
    </div>

    <x-auth-session-status class="mb-5" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}" class="space-y-5">
        @csrf

        <div>
            <x-input-label for="email" value="Email" />
            <x-text-input id="email" class="mt-1.5 block w-full" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" placeholder="nama@ganapatra.id" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="password" value="Password" />
            <x-text-input id="password" class="mt-1.5 block w-full" type="password" name="password" required autocomplete="current-password" placeholder="••••••••••" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <label for="remember_me" class="flex items-center gap-2.5 text-sm text-slate-600">
            <input id="remember_me" type="checkbox" name="remember" class="rounded border-navy-200 text-navy-900 focus:ring-gold-400">
            <span>Ingat saya</span>
        </label>

        <div class="flex items-center justify-between gap-4 pt-1">
            @if (Route::has('password.request'))
                <a class="text-sm font-medium text-navy-600 underline-offset-4 hover:text-navy-900 hover:underline" href="{{ route('password.request') }}">
                    Lupa password?
                </a>
            @endif

            <x-primary-button>Masuk</x-primary-button>
        </div>
    </form>
</x-guest-layout>
