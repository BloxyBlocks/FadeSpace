<!DOCTYPE html>
<html lang="es" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Acceso' }} · {{ config('app.name', 'FadeSpace') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="flex min-h-full items-center justify-center bg-slate-950 px-4 py-10 text-slate-900">
    <main class="w-full max-w-md">
        {{ $slot }}
    </main>

    @livewireScripts
</body>
</html>
