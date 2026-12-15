<x-app-layout>
    <x-slot name="header">
        <p class="text-[10px] font-semibold uppercase tracking-[0.22em] text-slate-400">Akun</p>
        <h2 class="mt-1 text-xl font-semibold text-navy-950">Profil saya</h2>
    </x-slot>

    <div class="space-y-6">
        <div class="rounded-2xl border border-navy-100 bg-white p-6 shadow-sm sm:p-8">
            <div class="max-w-xl">
                @include('profile.partials.update-profile-information-form')
            </div>
        </div>

        <div class="rounded-2xl border border-navy-100 bg-white p-6 shadow-sm sm:p-8">
            <div class="max-w-xl">
                @include('profile.partials.update-password-form')
            </div>
        </div>
    </div>
</x-app-layout>
