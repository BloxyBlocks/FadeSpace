<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $errorCode ?? 'Error' }} · {{ config('app.name', 'FadeSpace') }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #020617; color: #e2e8f0; font-family: ui-sans-serif, system-ui, sans-serif; padding: 24px; }
        .card { max-width: 32rem; width: 100%; background: #0f172a; border: 1px solid #1e293b; border-radius: 16px; padding: 32px; }
        .code { font-size: 12px; letter-spacing: .18em; text-transform: uppercase; color: #fb923c; font-weight: 700; }
        h1 { font-size: 22px; margin: 16px 0 8px; }
        p { color: #94a3b8; line-height: 1.6; }
        a { color: #fb923c; font-weight: 600; text-decoration: none; }
    </style>
</head>
<body>
    <div class="card">
        <p class="code">{{ $errorCode ?? 'ERROR' }}</p>
        <h1>No pudimos completar la operación</h1>
        <p>{{ $message ?? 'Intenta de nuevo en unos segundos.' }}</p>
        <p><a href="{{ url('/') }}">Volver al panel</a></p>
    </div>
</body>
</html>
