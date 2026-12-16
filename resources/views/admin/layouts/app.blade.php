<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>@yield('title', 'Dashboard') — Admin Ganapatra</title>

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen bg-slate-100 font-sans text-slate-800 antialiased" x-data="{ sidebarOpen: false }">
        <div class="min-h-screen lg:flex">
            @include('admin.partials.sidebar')

            <div class="flex min-h-screen flex-1 flex-col lg:pl-72">
                @include('admin.partials.topbar')

                <main class="flex-1 px-4 pb-10 pt-6 sm:px-6 lg:px-8">
                    <div class="mx-auto w-full max-w-7xl">
                        @include('admin.partials.flash')
                        @yield('content')
                    </div>
                </main>

                <footer class="px-6 pb-6 text-xs text-slate-400">
                    Ganapatra · Sistem Manajemen Internal
                </footer>
            </div>
        </div>

        @stack('scripts')
    </body>
</html>
