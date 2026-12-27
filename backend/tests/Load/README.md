# Pruebas de carga y concurrencia F1 (T-171, RNF-02/RNF-03)

Scripts para validar los objetivos de rendimiento de F1 contra **MySQL 8.4 y Redis reales**
(no SQLite en memoria):

| Archivo | Propósito | Umbral |
|---|---|---|
| `seed-load-data.php` | Siembra 200 tenants (1 barbero, 1 servicio de 30 min, horario 08:00–20:00, 1 cliente con token) y genera `load-fixture.json` | — |
| `availability.js` (k6) | `GET /api/v1/public/availability` con carga constante de 50 req/s durante 20 s | p95 < **300 ms**, errores < 1 % |
| `confirmation.js` (k6) | `POST /api/v1/public/appointments` con 20 VUs y 400 confirmaciones únicas (tenant, franja) | p95 < **600 ms**, errores < 1 % |
| `booking-race.php` | 50 confirmaciones simultáneas sobre la misma franja con `curl_multi` | exactamente 1 × `201`, 49 × `409`, 1 cita en BD |
| `ws-latency.mjs` (Node ≥ 22) | Carga WebSocket contra Reverb: N conexiones concurrentes al canal `fadespace.probe`, eventos por la API HTTP firmada y latencia `recibido - emitted_at` | 1.000 conexiones, p95 < **200 ms**, entrega ≥ 99 % |
| `ws-latency.js` (k6) | Variante k6 del mismo escenario WebSocket (métrica `ws_latency_ms` y `ws_connections_ready`) | 1.000 conexiones, p95 < **200 ms**, entrega ≥ 99 % |

## Requisitos

- PHP 8.4 con extensiones `pdo_mysql` y `curl`.
- MySQL 8.4, Redis y un servidor HTTP sirviendo `backend/public` con al menos 4–20 workers PHP
  (para staging/producción usar el stack de `compose.staging.yaml`; en local se recomienda Nginx +
  varios `php-cgi`/PHP-FPM porque `artisan serve` es monohilo).
- [k6](https://k6.io/) (probado con v2.4.0).
- Variables de entorno de Laravel apuntando a la base/Redis de pruebas (por ejemplo
  `DB_DATABASE=fadespace_load`, `REDIS_PORT=6380`). **Nunca ejecutar `--fresh` contra producción.**

## Procedimiento

```bash
# 1. Desde backend/, con la base de carga configurada:
php tests/Load/seed-load-data.php --fresh --tenants=200 --output=tests/Load/load-fixture.json

# 2. Desde backend/tests/Load/ (K6_SUMMARY_PATH es relativo a este directorio):
cd tests/Load
K6_SUMMARY_PATH=../../../docs/status/evidence/E-07/load-availability-summary.json \
  k6 run availability.js

# 3. La confirmación consume franjas libres: re-sembrar antes de ejecutarla.
cd ../..
php tests/Load/seed-load-data.php --fresh --tenants=200 --output=tests/Load/load-fixture.json
cd tests/Load
K6_SUMMARY_PATH=../../../docs/status/evidence/E-07/load-confirmation-summary.json \
  k6 run confirmation.js

# 4. Carrera de concurrencia (desde backend/, con el servidor apuntando a MySQL/Redis reales):
cd ../..
php tests/Load/booking-race.php --base-url=http://127.0.0.1:8000 \
  --output=../docs/status/evidence/E-07/concurrency-race.json
```

Variables útiles de k6: `BASE_URL`, `LOAD_FIXTURE`, `AVAILABILITY_RATE`, `AVAILABILITY_DURATION`,
`CONFIRMATION_VUS`, `CONFIRMATION_ITERATIONS`, `K6_SUMMARY_PATH`. El fixture contiene tokens Sanctum de
prueba: `backend/tests/Load/load-fixture.json` está ignorado por git.

El detalle de la ejecución de E-07 (entorno local con MySQL 8.4.3, Redis 5.0.14.1, Nginx 1.30.6 y
PHP 8.4.12) y sus métricas están en `docs/status/E-07-report.md`.

## Tiempo real — WebSocket 1.000 conexiones (T-207, RNF-01/RNF-02)

`ws-latency.mjs` no necesita k6 (solo Node.js ≥ 22 con `WebSocket` y `fetch` nativos). Abre las
conexiones, se suscribe al canal público `fadespace.probe`, publica eventos `realtime.probe` mediante la
API HTTP de Reverb firmada con HMAC-SHA256 (mismo protocolo que Pusher) y calcula la latencia con
`Date.now() - Date.parse(payload.emitted_at)`. Sale con código `0` si cumple todos los umbrales, `2` si
no los cumple y `1` ante un error de ejecución.

```bash
# Desde backend/ (Reverb arriba y escalado con Redis; un nodo por URL):
node tests/Load/ws-latency.mjs --connections=1000 --events=10 --interval-ms=200 \
  --ws-urls=ws://127.0.0.1:8080,ws://127.0.0.1:8081 \
  --http-url=http://127.0.0.1:8080 \
  --output=../docs/status/evidence/E-08/ws-latency-1000.json

# Equivalentes por entorno: CONNECTIONS, EVENTS, WS_URLS, HTTP_URL, APP_ID, APP_KEY,
# APP_SECRET, INTERVAL_MS, CONNECT_TIMEOUT_MS, DRAIN_MS, THRESHOLD_MS, MIN_DELIVERY_RATE, OUTPUT.
```

`ws-latency.js` es la variante k6 equivalente (`CONNECTIONS=1000 EVENTS=10 EMITTER_START_SECONDS=15
WS_URLS=... k6 run ws-latency.js`; variables `WS_URLS`, `HTTP_URL`, `APP_ID`, `APP_KEY`, `APP_SECRET`,
`CONNECTIONS`, `EVENTS`, `INTERVAL_MS`, `EMITTER_START_SECONDS`, `DRAIN_MS`, `THRESHOLD_MS`,
`MIN_READY_CONNECTIONS`, `K6_SUMMARY_PATH`).

> **Límite de Windows en desarrollo:** PHP NTS sobre Windows usa `stream_select()` y cada proceso
> Reverb acepta ~253 conexiones (límite de 256 *file descriptors*). Para la corrida local de 1.000
> conexiones se levantaron **5 nodos** Reverb (`--scale reverb=5` en Linux/Compose o 5 procesos
> `reverb:start` con `REVERB_SCALING_ENABLED=true`) y se repartieron 200 clientes por nodo. En
> Linux/Docker la imagen de producción incluye `ext-ev` (epoll), por lo que un solo nodo no tiene ese
> techo. Resultado local del 2026-12-25: **1.000/1.000 conexiones, 10.000/10.000 entregas, p50 18 ms,
> p95 42 ms, p99 52 ms**; evidencia en `docs/status/evidence/E-08/ws-latency-1000.json`.
