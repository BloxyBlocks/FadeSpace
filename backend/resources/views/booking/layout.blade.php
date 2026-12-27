@php
    $brand = $context['brand'];
    $mix = static function (string $hex, string $with, float $weight): string {
        $channels = static fn (string $color): array => [
            hexdec(substr($color, 1, 2)),
            hexdec(substr($color, 3, 2)),
            hexdec(substr($color, 5, 2)),
        ];
        [$r1, $g1, $b1] = $channels($hex);
        [$r2, $g2, $b2] = $channels($with);

        return sprintf(
            '#%02X%02X%02X',
            (int) round($r1 * $weight + $r2 * (1 - $weight)),
            (int) round($g1 * $weight + $g2 * (1 - $weight)),
            (int) round($b1 * $weight + $b2 * (1 - $weight)),
        );
    };
    $primaryStrong = $mix($brand['primary_color'], '#000000', 0.78);
    $primarySoft = $mix($brand['primary_color'], '#FFFFFF', 0.12);
    $criticalCss = preg_replace(
        ['!/\*.*?\*/!s', '/\s+/'],
        ['', ' '],
        (string) file_get_contents(resource_path('css/booking.css')),
    );
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $context['locale'] ?? 'es_CO') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="{{ $brand['primary_color'] }}">
    <meta name="description" content="Reserva tu cita en {{ $context['business_name'] }}: elige servicio, barbero y horario en línea.">
    <title>@yield('title', 'Reservar cita') · {{ $context['business_name'] }}</title>
    <style>{!! $criticalCss !!}</style>
    <style>:root{--fs-primary:{{ $brand['primary_color'] }};--fs-on-primary:{{ $brand['on_primary'] }};--fs-primary-strong:{{ $primaryStrong }};--fs-primary-soft:{{ $primarySoft }};--fs-secondary:{{ $brand['secondary_color'] }};--fs-on-secondary:{{ $brand['on_secondary'] }};--fs-accent:{{ $brand['accent_color'] }};}</style>
</head>
<body>
    <a class="skip-link" href="#contenido">Saltar al contenido</a>

    <header class="site-header">
        <div class="container header-inner">
            <a class="brand" href="{{ route('booking.show') }}">
                <span class="brand-mark" aria-hidden="true">{{ $context['initials'] }}</span>
                <span>
                    <strong>{{ $context['business_name'] }}</strong>
                    <small>Reserva en línea</small>
                </span>
            </a>
            <nav aria-label="Navegación principal">
                <a href="{{ route('booking.show') }}" @if (request()->routeIs('booking.show')) aria-current="page" @endif>Reservar</a>
                <a href="{{ route('booking.appointments') }}" @if (request()->routeIs('booking.appointments')) aria-current="page" @endif>Mi cita</a>
            </nav>
        </div>
    </header>

    <main id="contenido" class="container main">
        @yield('content')
    </main>

    <footer class="site-footer">
        <div class="container">{{ $context['business_name'] }} · Reservas en línea con FadeSpace</div>
    </footer>

    <script id="booking-config" type="application/json">{!! json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
    @vite('resources/js/booking.js')
</body>
</html>
