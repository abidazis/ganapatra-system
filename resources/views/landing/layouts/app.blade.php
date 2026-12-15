<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>@yield('title', ($companyName ?? 'Ganapatra').' — Sewa Kostum, Seragam & Atribut Paskibra')</title>
        <meta name="description" content="@yield('meta_description', 'Ganapatra menyewakan kostum, seragam, dan atribut paskibra untuk sekolah, instansi, dan komunitas. Cek ketersediaan dan ajukan sewa dengan mudah.')">

        <link rel="canonical" href="{{ url()->current() }}">

        <meta property="og:type" content="website">
        <meta property="og:site_name" content="{{ $companyName ?? 'Ganapatra' }}">
        <meta property="og:title" content="@yield('title', ($companyName ?? 'Ganapatra').' — Sewa Kostum, Seragam & Atribut Paskibra')">
        <meta property="og:description" content="@yield('meta_description', 'Ganapatra menyewakan kostum, seragam, dan atribut paskibra untuk sekolah, instansi, dan komunitas.')">
        <meta property="og:url" content="{{ url()->current() }}">
        @hasSection('og_image')
            <meta property="og:image" content="@yield('og_image')">
        @endif

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen bg-cream font-sans text-slate-800">
        @include('landing.partials.header')

        <main>
            @yield('content')
        </main>

        @include('landing.partials.footer')
        @include('landing.partials.whatsapp-button')
    </body>
</html>
