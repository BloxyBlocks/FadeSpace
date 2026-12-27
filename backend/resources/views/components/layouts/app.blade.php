<!DOCTYPE html>
<html lang="es" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Panel' }} · {{ config('app.name', 'FadeSpace') }}</title>
    <style>[x-cloak] { display: none !important; }</style>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-full bg-slate-100 text-slate-900 antialiased">
@php
    $tenant = app(\App\Infrastructure\Tenancy\TenantContext::class)->tenant();
    $businessName = $tenant?->businessName ?? config('app.name', 'FadeSpace');
    $user = auth()->user();
    $navItems = [
        ['route' => 'dashboard', 'label' => 'Resumen', 'icon' => 'M3 12l9-9 9 9M5 10v10h5v-6h4v6h5V10'],
        ['route' => 'agenda', 'label' => 'Agenda', 'icon' => 'M8 7V3m8 4V3M4 11h16M5 5h14v16H5z'],
        ['route' => 'barbers', 'label' => 'Barberos', 'icon' => 'M16 11a4 4 0 10-8 0 4 4 0 008 0zm-4 6c-4 0-7 2-7 4h14c0-2-3-4-7-4z'],
        ['route' => 'services', 'label' => 'Servicios', 'icon' => 'M4 7h16M4 12h16M4 17h10'],
        ['route' => 'schedules', 'label' => 'Horarios', 'icon' => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'],
        ['route' => 'settings', 'label' => 'Configuración', 'icon' => 'M12 15a3 3 0 100-6 3 3 0 000 6zm8-3a8 8 0 01-.2 1.8l2 1.6-2 3.4-2.4-.9a8 8 0 01-1.6 1l-.3 2.5h-4l-.3-2.5a8 8 0 01-1.6-1l-2.4.9-2-3.4 2-1.6A8 8 0 014 12c0-.6.1-1.2.2-1.8l-2-1.6 2-3.4 2.4.9a8 8 0 011.6-1L8.5 2.6h4l.3 2.5a8 8 0 011.6 1l2.4-.9 2 3.4-2 1.6c.1.6.2 1.2.2 1.8z'],
        ['route' => 'audit', 'label' => 'Auditoría', 'icon' => 'M9 12h6m-6 4h6M7 4h10a2 2 0 012 2v14l-3-2-3 2-3-2-3 2V6a2 2 0 012-2z'],
    ];
@endphp

<div x-data="{ sidebarOpen: false }" class="min-h-screen lg:flex">
    <div x-cloak x-show="sidebarOpen" x-transition.opacity class="fixed inset-0 z-30 bg-slate-900/60 lg:hidden" @click="sidebarOpen = false"></div>

    <aside class="fixed inset-y-0 left-0 z-40 w-64 transform bg-slate-900 text-slate-100 transition-transform lg:relative lg:translate-x-0"
           x-bind:class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'">
        <div class="flex h-16 items-center gap-3 border-b border-white/10 px-5">
            <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-orange-500 text-sm font-black text-slate-900">FS</span>
            <div class="min-w-0">
                <p class="truncate text-sm font-semibold">{{ $businessName }}</p>
                <p class="text-xs text-slate-400">Panel administrativo</p>
            </div>
        </div>

        <nav class="mt-4 space-y-1 px-3">
            @foreach ($navItems as $item)
                @php($active = request()->routeIs($item['route']))
                <a href="{{ route($item['route']) }}"
                   class="{{ $active ? 'bg-orange-500 text-slate-900' : 'text-slate-300 hover:bg-white/10 hover:text-white' }} flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition">
                    <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}"/>
                    </svg>
                    {{ $item['label'] }}
                </a>
            @endforeach
        </nav>

        <div class="absolute inset-x-0 bottom-0 border-t border-white/10 p-4 text-xs text-slate-400">
            <p class="font-medium text-slate-200">{{ $user?->name }}</p>
            <p class="truncate">{{ $user?->phone }}</p>
            <form method="POST" action="{{ route('logout') }}" class="mt-3">
                @csrf
                <button type="submit" class="w-full rounded-lg border border-white/15 px-3 py-2 text-xs font-semibold text-slate-200 transition hover:bg-white/10">
                    Cerrar sesión
                </button>
            </form>
        </div>
    </aside>

    <div class="flex min-w-0 flex-1 flex-col">
        <header class="sticky top-0 z-20 flex h-16 items-center justify-between gap-4 border-b border-slate-200 bg-white/90 px-4 backdrop-blur lg:px-8">
            <div class="flex items-center gap-3">
                <button type="button" class="rounded-lg p-2 text-slate-600 hover:bg-slate-100 lg:hidden" @click="sidebarOpen = true" aria-label="Abrir menú">
                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16"/>
                    </svg>
                </button>
                <h1 class="text-lg font-semibold text-slate-900">{{ $title ?? 'Panel' }}</h1>
            </div>
            <div class="hidden text-right text-xs text-slate-500 sm:block">
                <p class="font-medium text-slate-700">{{ $businessName }}</p>
                <p>{{ now()->format('d/m/Y H:i') }}</p>
            </div>
        </header>

        <main class="flex-1 px-4 py-6 lg:px-8 lg:py-8">
            {{ $slot }}
        </main>
    </div>
</div>

@livewireScripts
</body>
</html>
