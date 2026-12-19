<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" href="{{ asset('komiu-logo.png') }}">
    <title>@yield('title', 'Masuk - Komiu Project')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-full items-center justify-center bg-night px-4 py-10 text-espresso">
    <main class="relative z-10 flex w-full justify-center">
        @yield('content')
    </main>
    @stack('scripts')
</body>
</html>
