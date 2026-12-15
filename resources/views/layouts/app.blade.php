<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ isset($title) ? $title.' — ' : '' }}{{ config('app.name', 'Ganapatra') }}</title>

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen bg-cream font-sans text-slate-800">
        <header class="border-b border-navy-100 bg-white">
            <div class="mx-auto flex h-16 max-w-5xl items-center justify-between gap-4 px-4 sm:px-6">
                <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-3">
                    <x-application-logo class="h-9 w-9 text-navy-950" />
                    <span class="text-sm font-semibold tracking-wide text-navy-950">Ganapatra</span>
                </a>

                <div class="flex items-center gap-4">
                    <a href="{{ route('admin.dashboard') }}" class="text-sm font-medium text-navy-600 hover:text-navy-900">Dashboard</a>
                    <a href="{{ route('profile.edit') }}" class="text-sm font-medium text-navy-600 hover:text-navy-900">Profil</a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="text-sm font-medium text-slate-500 hover:text-brand-600">Keluar</button>
                    </form>
                </div>
            </div>
        </header>

        @isset($header)
            <div class="border-b border-navy-100 bg-white/70">
                <div class="mx-auto max-w-5xl px-4 py-7 sm:px-6">
                    {{ $header }}
                </div>
            </div>
        @endisset

        <main class="mx-auto max-w-5xl px-4 py-8 sm:px-6">
            {{ $slot }}
        </main>
    </body>
</html>
