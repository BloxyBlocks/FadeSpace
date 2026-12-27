# Informe de implementación — E-08 «Tiempo real (Laravel Reverb)»

**Épica:** E-08 · **Fase:** F2 — Tiempo real y movilidad  
**Fecha:** 2026-12-25  
**Autor:** Diego Alejandro Zamora Gallego  
**Alcance:** T-201…T-208 de `docs/03-tasks.md`  
**Estado:** **E-08 implementada y verificada en local**; T-201…T-208 en `[x]`. Las mediciones son de *loopback* en
Windows; el despliegue público en *staging*, la compilación Docker (`ext-ev`), la ejecución real de Supervisor,
k6 y la validación en dispositivo real (T-008 `[~]`) quedan pendientes y se detallan en §6.

---

## 1. Resumen ejecutivo

| Estado | Tareas |
|---|---|
| Completadas en local | **8** — T-201 (Reverb, escalado Redis, Supervisor), T-202 (canales *tenant-scoped*), T-203 (*broadcasts* `afterCommit` versionados), T-204 (display token y autorización de canales), T-205 (*snapshots*), T-206 (monitor sintético de latencia), T-207 (carga WebSocket 1.000 conexiones), T-208 (degradación segura y sondeo cada 15 s) |

Entregables principales:

- **Infraestructura Reverb:** servicio `reverb` con *healthcheck* `/up` en `compose.yaml` y `compose.staging.yaml`,
  proxy WebSocket `/app/` en Nginx local y *staging*, escalado horizontal con Redis Pub/Sub
  (`REVERB_SCALING_ENABLED=true`), configuración de Supervisor para VPS sin Compose y `REVERB_REPLICAS` en
  `scripts/deploy-staging.sh`. La imagen PHP añade `libev-dev` + `pecl install redis ev` para usar `ext-ev`
  (epoll) en Linux.
- **Canales y autorización:** cuatro canales privados `tenant.{id}.{admin,barber.{id},queue,availability.{id}}`
  autorizados por tenant, rol y estado activo; tokens Sanctum de cliente (`customer:booking`) y *display tokens*
  `fsd_...` con hash SHA-256, revocación y `last_used_at` (`display_devices`, comando `realtime:display-token`).
- **Eventos versionados:** 8 clases de broadcast (`AppointmentConfirmed`, `AppointmentCancelled`,
  `AppointmentRescheduled`, `AppointmentStatusChanged`, `WalkInQueued`, `QueueUpdated`, `ChairBlocked`,
  `TransactionRegistered`) con `ShouldBroadcastNow` + `ShouldDispatchAfterCommit` y sobre
  `{version: 1, emitted_at, tenant_id, data}`; nombres de cliente minimizados (`Juan P.`) sin teléfono ni
  `customer_id` (RN-29).
- **Resincronización y degradación:** *snapshots* REST de agenda del barbero, fila y disponibilidad;
  `RealtimePollingFallback` que sondea de inmediato y cada 15 s mientras no hay conexión y se detiene al conectar;
  `RealtimeBroadcaster` captura fallos de Reverb/Redis, registra `realtime.broadcast_failed` y no revierte la
  operación de negocio.
- **Evidencia de rendimiento local:** sonda sintética **40/40 eventos, p50 5,043 ms, p95 19,293 ms**
  (`latency-probe.json`); carga WebSocket con 5 nodos Reverb/Redis **1.000/1.000 conexiones, 10.000/10.000
  entregas (100 %), p50 18 ms, p95 42 ms, p99 52 ms** (`ws-latency-1000.json`).

**Verificación ejecutada:** `composer quality` en verde con Pint limpio, PHPStan nivel 8 sin errores,
`composer audit --locked` sin avisos y Pest **243 pruebas / 1487 aserciones**; subconjunto Realtime +
Resilience **32 pruebas / 357 aserciones**. Paquete `fadespace_realtime`: `flutter analyze` sin avisos y
**16 pruebas** en verde. Por avisos de seguridad del 2026-12-22/25 se actualizaron `league/commonmark`
2.10.12 → 2.11.5 y `predis/predis` 3.8.1 → 3.8.2.

---

## 2. Detalle por tarea

### T-201 — Reverb, escalado horizontal con Redis y Supervisor `[x]`

**Implementado**

- `backend/config/reverb.php`: `allowed_origins` se construye desde `REVERB_ALLOWED_ORIGINS` (lista separada por
  comas; `*` por defecto en local). `infra/env/staging.env.example` fija `REVERB_ALLOWED_ORIGINS=https://staging.example.com`,
  `REVERB_SCALING_ENABLED=true`, `REVERB_HOST=reverb`, `REVERB_PORT=8080` y `REVERB_SCHEME=http` (TLS termina en Nginx).
- `compose.yaml` y `compose.staging.yaml`: servicio `reverb` (`php artisan reverb:start --host=0.0.0.0 --port=8080`)
  con *healthcheck* `http://127.0.0.1:8080/up`; `nginx` depende de `app` y `reverb` en estado *healthy*. El
  `reverb` de *staging* usa Redis interno para Pub/Sub y no publica puertos al exterior.
- `infra/docker/nginx/default.conf` y `templates/staging.conf.template`: *location* `/app/` con *upgrade* WebSocket
  hacia `reverb:8080` (en local el resto de `/` va a PHP-FPM).
- `infra/docker/php/Dockerfile`: instala `libev-dev`, `pecl install redis ev` y habilita `ev` (y `redis`) en la
  imagen de producción; en Linux Reverb usa epoll en lugar de `stream_select()`.
- `infra/supervisor/{supervisord.conf,reverb.conf,README.md}`: programa `fadespace-reverb`
  (`/usr/local/bin/php /var/www/html/artisan reverb:start --host=0.0.0.0 --port=8080`), `autorestart`,
  `stopsignal=TERM`, `stopwaitsecs=10`, `REVERB_SCALING_ENABLED=true`; el README indica `numprocs=1` por
  host/puerto y escalar con más hosts o réplicas de contenedor, nunca con `numprocs > 1` en el mismo puerto.
- `scripts/deploy-staging.sh`: exige `REVERB_APP_ID`, `REVERB_APP_KEY` y `REVERB_APP_SECRET` (junto al resto de
  variables obligatorias), rechaza valores `cambia-esta*`, levanta primero `reverb` con
  `--scale reverb=$REVERB_REPLICAS` (por defecto 1) y `--wait`, y continúa con `app`, `nginx`, `scheduler`, etc.
- `docs/runbooks/deployment-staging.md` y `docs/runbooks/realtime-monitoring.md` documentan variables, escalado,
  comprobaciones y diagnóstico.

**Validado en local**

- `docker compose config --quiet` (local) y `docker compose --env-file infra/env/staging.env -f compose.staging.yaml config --quiet`
  (copia temporal de `.example`, eliminada después): salida 0.
- `bash -n scripts/*.sh`: salida 0; `node --check` de ambos *harnesses* WebSocket: salida 0.
- Plantilla Nginx local y `staging.conf.template` renderizada con certificado autofirmado temporal: `nginx -t`
  correcto en ambas (Nginx 1.30.6).
- Escalado horizontal real en local: **5 procesos Reverb** (puertos 8080–8084) con `REVERB_SCALING_ENABLED=true`
  y Redis 5.0.14.1 compartido; 1.000 conexiones repartidas en los 5 nodos, 10.000 entregas (ver T-207).

**Pendiente:** `docker build`, `docker compose up` y `deploy-staging.sh` reales no se ejecutaron porque el daemon
Docker no estaba disponible en la máquina; `ext-ev` no se compiló aquí y las configuraciones de Supervisor no se
probaron con un `supervisord` real. Se cierra al desplegar en el VPS de *staging* (T-170).

### T-202 — Canales privados *tenant-scoped* `[x]`

**Implementado**

- `backend/routes/channels.php` + `Infrastructure/Tenancy/TenantChannelAuthorizer` y
  `Infrastructure/Realtime/RealtimeChannels`: `tenant.{id}.admin`, `tenant.{id}.barber.{id}`, `tenant.{id}.queue`
  y `tenant.{id}.availability.{id}` (siempre `PrivateChannel`).
- Reglas: el canal `admin` exige administrador activo del tenant; `barber.{id}` permite al administrador o al
  propio barbero activo del tenant; `queue` permite personal activo, cliente del tenant no anonimizado con
  `customer:booking` o *display token* del tenant; `availability.{id}` permite personal/cliente del tenant para un
  barbero activo y **rechaza** *display tokens*. Los canales con formato inválido o de otro tenant se rechazan.
- `ChannelAuthorizationTest`: **12 pruebas** (incluye tokens ajenos, display token revocado, cliente anonimizado,
  barbero ajeno/inactivo y canales mal formados).

### T-203 — Eventos de dominio → *broadcasts* `afterCommit` versionados `[x]`

**Implementado**

- Ocho clases en `backend/app/Infrastructure/Realtime/Broadcasts/*` (las siete del enunciado más
  `AppointmentRescheduled`), `final`, con `ShouldBroadcastNow` + `ShouldDispatchAfterCommit`, registradas en
  `Infrastructure/Realtime/RealtimeServiceProvider`. `RealtimeBroadcaster` entrega el broadcast cuando el evento
  de dominio ya quedó confirmado y `RealtimePayload::envelope()` arma el sobre:

  ```json
  { "version": 1, "emitted_at": "2026-12-25T15:14:05.025Z", "tenant_id": "…", "data": { } }
  ```

- `broadcastAs()` usa el nombre corto de la clase; `broadcastOn()` devuelve los canales privados de la tabla.
- Datos minimizados: `RealtimeAppointmentPayload` y `CustomerDisplayName` exponen nombre de pila + inicial del
  apellido (`Juan P.`, con respaldo `Cliente`) y excluyen teléfono, `customer_id` y apellido completo; la variante
  de agenda del personal añade los detalles que necesita el barbero.

| Evento | Canales |
|---|---|
| `AppointmentConfirmed` | `admin`, `barber.{barberId}` |
| `AppointmentCancelled` | `admin`, `barber.{barberId}` |
| `AppointmentRescheduled` (extra) | `admin`, `barber.{barberId}` |
| `AppointmentStatusChanged` | `admin`, `barber.{barberId}`, `queue`, `availability.{barberId}` |
| `WalkInQueued` | `admin`, `barber.{barberId}`, `queue`, `availability.{barberId}` |
| `QueueUpdated` | `queue` (y `barber.{barberId}` si el evento trae barbero) |
| `ChairBlocked` | `admin`, `queue`, `availability.{barberId}` |
| `TransactionRegistered` | `admin`, `barber.{barberId}` |

- `BroadcastDeliveryTest`: **10 pruebas** (canales, sobre versionado, `emitted_at`, `afterCommit`, minimización y
  ausencia de emisión cuando el caso de uso falla). En tests, el driver `recording` (`tests/Support/RecordingBroadcaster.php`)
  captura los broadcasts porque `RefreshDatabase` envuelve cada prueba en una transacción externa.

### T-204 — Autorización de canales con token de cliente y *display token* `[x]`

**Implementado**

- Middleware `ResolveRealtimePrincipal` (alias `realtime.principal`): acepta el usuario Sanctum o un *display
  token* `fsd_<48 hex>` por `X-Display-Token`, campo `display_token` o `Authorization: Bearer fsd_...`; ante
  ausencia de credenciales responde `401 UNAUTHENTICATED`.
- Tabla/modelo `display_devices` (migración `2026_12_25_000001_create_display_devices_table.php`):
  `DisplayDeviceTokens` guarda solo el hash SHA-256, soporta revocación (`revoked_at`), `last_used_at` y
  aislamiento por tenant; `DisplayPrincipal` representa el dispositivo; comando
  `php artisan realtime:display-token` para emitir/rotar tokens.
- La ruta de autorización de broadcasting (`routes/channels.php` vía `withBroadcasting(...)`) usa la cadena
  `web`, `tenant`, `tenant.active`, `realtime.principal` y queda exenta de CSRF.
- Reglas del token de cliente: mismo tenant, no anonimizado y `tokenCan('customer:booking')`; un token de cliente
  o de personal nunca accede a un tenant ajeno y un display token solo entra a `tenant.{id}.queue`.
- La gestión gráfica y auditoría de dispositivos queda para T-243/T-244 (E-11); aquí se entrega la base de datos,
  emisión, revocación y autorización.

### T-205 — Endpoints de *snapshot* para resincronización `[x]`

**Implementado** (`backend/app/Http/Controllers/Api/V1/Realtime/*`, form requests en
`Http/Requests/Api/V1/Realtime/*`, rutas en `routes/api.php` bajo `/api/v1/realtime/snapshots` + `tenant` +
`tenant.active`, respuestas envueltas con `RealtimePayload::envelope`):

| Endpoint | Principal | Notas |
|---|---|---|
| `GET /api/v1/realtime/snapshots/barber/{barber}/agenda` | `auth:sanctum` + `staff.token` | Fecha opcional; token de cliente → `401 UNAUTHENTICATED`; barbero ajeno o inexistente → `403 FORBIDDEN` |
| `GET /api/v1/realtime/snapshots/queue` | `realtime.principal` | Fecha opcional; personal, cliente o display; ordena silla → *walk-ins* por posición → citas; datos minimizados |
| `GET /api/v1/realtime/snapshots/availability` | `realtime.principal` | Requiere `barber_id`, `service_ids[]` y `date`; display token → `403 FORBIDDEN` |

- `SnapshotTest`: **6 pruebas** (permisos por rol/token, aislamiento, validación, orden de la fila y minimización
  de datos).

**Pendiente:** consumo desde la app del barbero en T-222/T-228.

### T-206 — Monitor sintético de latencia y pruebas de entrega `[x]`

**Implementado**

- Backend: `RealtimeProbe` (evento de broadcasting `realtime.probe` en el canal público `fadespace.probe`) y
  comando `php artisan realtime:probe --count=40 --interval=200`, que emite `emitted_at` UTC con microsegundos y
  un `probe_id` ULID.
- Móvil (`mobile/packages/fadespace_realtime`): `RealtimeEvent.emittedAt` (parseo a UTC), `RealtimeLatencyMonitor`
  (latencia `received_at - emitted_at`, resumen con p50/p95/mín/máx/umbral y `withinThreshold` estricto `< 200 ms`)
  y `tool/latency_probe.dart --max-p95=200` (salida 2 si el p95 no cumple).
- Pruebas: `ProbeCommandTest` (2), `BroadcastDeliveryTest` (10) y
  `test/realtime_latency_monitor_test.dart` (8).
- Medición local del 2026-12-25 (ver §3): **40/40 muestras, p50 5,043 ms, p95 19,293 ms, mín 3,271 ms,
  máx 20,771 ms, `within_threshold: true`** (`docs/status/evidence/E-08/latency-probe.json`).

### T-207 — Carga WebSocket: 1.000 conexiones concurrentes, p95 < 200 ms `[x]`

**Implementado**

- `backend/tests/Load/ws-latency.mjs` (Node ≥ 22, sin dependencias): abre N conexiones al protocolo Pusher de
  Reverb, se suscribe a `fadespace.probe`, publica eventos `realtime.probe` mediante la API HTTP de Reverb firmada
  con HMAC-SHA256 y calcula `recibido - emitted_at`. Falla con salida 2 si p95 ≥ 200 ms o la entrega < 99 %.
- `backend/tests/Load/ws-latency.js`: variante k6 equivalente (métricas `ws_latency_ms` y `ws_connections_ready`).
- `backend/tests/Load/README.md`: procedimiento, variables y nota del límite de Windows.
- Corrida local del 2026-12-25 (5 nodos Reverb con Redis, 10 eventos cada 200 ms): **1.000/1.000 conexiones en
  1.394 ms, 0 fallos de conexión, 0 errores de transporte, 10.000/10.000 muestras (entrega 100 %), p50 18 ms,
  p95 42 ms, p99 52 ms, mín 5 ms, máx 55 ms, `result: OK`** (`docs/status/evidence/E-08/ws-latency-1000.json`).
- `ws-latency.js` solo se validó con `node --check` porque k6 no está instalado en la máquina local.

### T-208 — Degradación segura: sondeo cada 15 s y locking MySQL `[x]`

**Implementado**

- `RealtimeBroadcaster::send()` envuelve `BroadcastManager::queue()` en `try/catch (Throwable)`: si Reverb o Redis
  fallan registra el warning `realtime.broadcast_failed` con clase de evento, excepción y mensaje, y devuelve
  `false`. El listener se ejecuta después del commit, así que la cita, su auditoría y la respuesta de negocio no se
  revierten.
- Móvil: `RealtimePollingFallback` (`lib/src/realtime_polling_fallback.dart`) sondea de inmediato y luego cada
  `15 s` mientras el estado no es `connected`, detiene el temporizador al conectar, lo reanuda al perder la
  conexión, evita solapamientos si un sondeo tarda más que el intervalo, notifica errores por `onError` sin lanzar
  excepciones y tiene `stop`/`dispose` idempotentes. Exportado en `lib/fadespace_realtime.dart`.
- La protección contra overbooking sigue siendo el locking MySQL `SELECT ... FOR UPDATE` validado en E-07
  (`concurrency-race.json`: 50 simultáneas → 1 × 201, 49 × 409, 1 cita); el WebSocket es solo transporte de
  notificaciones.
- Pruebas: `tests/Integration/Resilience/RedisDownTest` (**2 pruebas**: cita persistida y auditada con broadcast
  caído, segundo intento responde 409 y el *snapshot* sigue disponible; el broadcaster devuelve `false` y registra
  `realtime.broadcast_failed`) y `test/realtime_polling_fallback_test.dart` (**4 pruebas**: sondeo inmediato y cada
  15 s, pausa/reanudación, sin solapamiento con errores, `stop` idempotente).

**Pendiente:** prueba E2E con Redis realmente caído en *staging* (T-344).

---

## 3. Evidencia de latencia y carga

Entorno local: Windows, PHP 8.4.12 NTS, Laravel Reverb 1.15.0, Node.js v24.21.0, Redis 5.0.14.1 y 5 procesos
Reverb en `127.0.0.1:8080–8084` con `REVERB_SCALING_ENABLED=true`. Backend con `REVERB_HOST=127.0.0.1` para la
sonda. Mediciones de *loopback* en una sola máquina; no sustituyen una medición en *staging* público con WSS/TLS.

### Sonda sintética (`latency-probe.json`)

| Métrica | Valor | Umbral |
|---|---|---|
| Conexión | `ws://127.0.0.1:8080` (protocolo Pusher) | — |
| Muestras recibidas | **40 / 40** | — |
| p50 | **5,043 ms** | — |
| p95 | **19,293 ms** | < 200 ms |
| Mín / máx | 3,271 ms / 20,771 ms | — |
| `within_threshold` | `true` | — |

Procedimiento: `dart run tool/latency_probe.dart --url=ws://127.0.0.1:8080 --key=fadespace-local-key --duration=16 --max-p95=200 --output=docs/status/evidence/E-08/latency-probe.json`
en paralelo con `php artisan realtime:probe --count=40 --interval=200`.

### Carga WebSocket (`ws-latency-1000.json`)

| Métrica | Valor | Umbral |
|---|---|---|
| Conexiones objetivo / listas | 1.000 / **1.000** (1.394 ms) | 1.000 |
| Fallos de conexión / errores de transporte | 0 / 0 | — |
| Eventos emitidos / entregas esperadas | 10 / 10.000 | — |
| Entregas recibidas (tasa) | **10.000 (100 %)** | ≥ 99 % |
| p50 / p95 / p99 | 18 ms / **42 ms** / 52 ms | p95 < 200 ms |
| Mín / máx | 5 ms / 55 ms | — |
| Resultado | `OK` | — |

Comando: `node backend/tests/Load/ws-latency.mjs --connections=1000 --events=10 --interval-ms=200 --ws-urls=ws://127.0.0.1:8080,ws://127.0.0.1:8081,ws://127.0.0.1:8082,ws://127.0.0.1:8083,ws://127.0.0.1:8084 --http-url=http://127.0.0.1:8080 --connect-timeout-ms=20000 --drain-ms=1500 --output=<temporal>/ws-latency-1000.json`.

---

## 4. Hallazgos y correcciones

1. **Límite de Windows en PHP NTS (`stream_select`).** Cada proceso Reverb en Windows acepta ~253 conexiones
   (límite de 256 *file descriptors*), insuficiente para 1.000 conexiones con uno o dos nodos. Se levantaron
   **5 nodos Reverb** con Redis Pub/Sub y credenciales compartidas repartiendo 200 clientes por nodo; la corrida
   terminó con 1.000/1.000 conexiones y 10.000/10.000 entregas. En Linux la imagen de producción incorpora
   `ext-ev` (epoll) para evitar ese techo. Documentado en `tests/Load/README.md` y `infra/supervisor/README.md`.
2. **`localhost` IPv6 en Windows (~200 ms por broadcast).** Con `REVERB_HOST=localhost` el servidor PHP pagaba
   ~200 ms por petición a Reverb (`Invoke-WebRequest http://localhost:8080` ≈ 2.105 ms frente a ≈ 19,5 ms con
   `127.0.0.1`), lo que hacía fallar el presupuesto en la primera sonda. Las mediciones se repitieron con
   `REVERB_HOST=127.0.0.1` y dieron p95 19,293 ms; en Compose el backend usa el nombre de servicio `reverb`.
   Anotado en `mobile/packages/fadespace_realtime/README.md`.
3. **Entrega aislada del negocio y pruebas `afterCommit`.** Los broadcasts implementan `ShouldDispatchAfterCommit`,
   pero `RefreshDatabase` envuelve cada prueba en una transacción externa; para poder verificar la entrega y el
   camino de fallo se añadió el driver `recording` (`RecordingBroadcaster`, con modo de fallo) y
   `RealtimeBroadcaster` captura `Throwable` en lugar de propagarlo, de modo que un Reverb/Redis caído registra
   `realtime.broadcast_failed` y la operación de negocio continúa.
4. **Avisos de seguridad (2026-12-22/25).** `composer update league/commonmark predis/predis --with-dependencies`
   actualizó `league/commonmark` 2.10.12 → 2.11.5 y `predis/predis` 3.8.1 → 3.8.2; `composer audit --locked` quedó
   sin avisos y la suite completa siguió en verde. No se añadieron librerías PHP nuevas (C-17); en móvil se añadió
   `fake_async ^1.3.3` como dependencia de desarrollo para los tests del temporizador de 15 s.
5. **Correcciones de análisis estático (PHPStan nivel 8).** Durante la implementación se resolvieron 13 errores:
   comparación de timestamps en `DisplayDeviceTokens`, comprobación de interfaces con `class_implements` en
   `BroadcastDeliveryTest`, uso de `mockArtisan` en `ProbeCommandTest`, guarda `is_array` en `SnapshotTest`, `Log::spy()`
   en `RedisDownTest` (tolera logs de error ajenos de respuestas 409), closure no estática para
   `BroadcastManager::extend` en `tests/Pest.php`, tipo `list<string>` de canales en `RecordingBroadcaster` y orden
   de imports corregido por Pint.

---

## 5. Verificación ejecutada

```text
composer quality
  pint --test                       → passed
  phpstan analyse (nivel 8)         → passed, 0 errores
  composer audit --locked           → sin avisos de seguridad
  php artisan test --compact        → 243 pruebas / 1487 aserciones en verde

php artisan test --compact tests/Feature/Realtime tests/Integration/Resilience
  → 32 pruebas / 357 aserciones en verde (duration_ms 2702)

flutter analyze  (mobile/packages/fadespace_realtime)  → No issues found!
flutter test     (mobile/packages/fadespace_realtime)  → 16 pruebas en verde

docker compose config --quiet                                                → exit 0
docker compose --env-file infra/env/staging.env -f compose.staging.yaml config --quiet → exit 0
bash -n scripts/*.sh                                                         → exit 0
node --check backend/tests/Load/ws-latency.mjs  y  ws-latency.js            → exit 0
nginx -t (default.conf y staging.conf.template renderizado)                  → successful
node backend/tests/Load/ws-latency.mjs (5 nodos, 1.000 conexiones)          → OK, p95 42 ms
dart run tool/latency_probe.dart ... + php artisan realtime:probe           → 40/40, p95 19,293 ms, within_threshold true
```

Evidencias en `docs/status/evidence/E-08/`: `realtime-backend-tests.txt`, `mobile-tests.txt`,
`infra-validation.txt`, `latency-probe.json` y `ws-latency-1000.json`.

---

## 6. Límites y pendientes explícitos

| Elemento | Estado | Dónde se cierra |
|---|---|---|
| `docker build`, `docker compose up` y `deploy-staging.sh` reales; compilación de `ext-ev` en la imagen PHP | No ejecutados: el daemon Docker no estaba disponible en la máquina local; solo se validaron `compose config`, `bash -n` y `nginx -t` | T-170, al desplegar en el VPS de *staging* |
| Configuraciones de Supervisor (`infra/supervisor/*`) | Escritas y documentadas, no ejecutadas con un `supervisord` real | T-170 / VPS sin Compose |
| Variante k6 `ws-latency.js` | Solo `node --check`; k6 no está instalado en local. La corrida real de T-207 usó el *harness* Node equivalente `ws-latency.mjs` | Ejecutar `k6 run ws-latency.js` en un entorno con k6 o en *staging* |
| Mediciones de latencia y carga en *staging* público (WSS/TLS, DNS real, Redis 7 en contenedor, nodos Reverb en contenedores) | Pendientes: las cifras de §3 son *loopback* en Windows con Redis 5.0.14.1 y 5 procesos locales | T-170 y T-344 al existir *staging* |
| T-008 (validación en dispositivo real) | Sigue `[~]`: la sonda local y `spikes/t008/latency-40.json` (p95 18,820 ms) cubren la medición sintética; falta dispositivo real y *staging* | T-008 / T-170 |
| Prueba E2E de degradación con Redis realmente caído en *staging* | En local se prueba fallo de broadcast simulado, ausencia de reversión, reintento 409, *snapshot* disponible y sondeo cada 15 s | T-344 |
| Gestión/auditoría de *display devices* y UI de TV | Solo comando `realtime:display-token`, modelo y autorización; la UI/auditoría y la pantalla TV quedan para E-11 | T-243, T-244, T-245 |
| Consumo de *snapshots* y reconexión en apps móviles | Paquete `fadespace_realtime` y endpoints listos; la integración en la app del barbero queda pendiente | T-222, T-228 |
| Primer *run* remoto de CI con los cambios de E-08 | Sin *push* ni ejecución remota en este entorno; los cambios están en el árbol de trabajo local | Primer *push*/PR |

---

## 7. Inventario de archivos principales

```text
backend/
  config/reverb.php
  routes/{api.php,channels.php}
  bootstrap/{app.php,providers.php}
  app/Infrastructure/Realtime/
    {RealtimeBroadcaster,RealtimePayload,RealtimeAppointmentPayload,CustomerDisplayName,RealtimeChannels,RealtimeProbe,
     RealtimeServiceProvider,DisplayDeviceTokens,DisplayPrincipal}.php
    Broadcasts/{AppointmentConfirmed,AppointmentCancelled,AppointmentRescheduled,AppointmentStatusChanged,
                WalkInQueued,QueueUpdated,ChairBlocked,TransactionRegistered}.php
  app/Infrastructure/Tenancy/TenantChannelAuthorizer.php
  app/Infrastructure/Persistence/Eloquent/Models/DisplayDevice.php
  database/migrations/2026_12_25_000001_create_display_devices_table.php
  app/Http/Middleware/ResolveRealtimePrincipal.php
  app/Http/Controllers/Api/V1/Realtime/{BarberAgendaSnapshotController,QueueSnapshotController,AvailabilitySnapshotController}.php
  app/Http/Requests/Api/V1/Realtime/*.php
  app/Console/Commands/{RealtimeProbeCommand,DisplayDeviceTokenCommand}.php
  app/Application/Billing/Events/*  ·  app/Application/Queue/*  ·  app/Application/Catalog/Events/*  (eventos de dominio)
  tests/Feature/Realtime/{BroadcastDeliveryTest,ChannelAuthorizationTest,ProbeCommandTest,SnapshotTest}.php
  tests/Integration/Resilience/RedisDownTest.php
  tests/Support/RecordingBroadcaster.php  ·  tests/Pest.php
  tests/Load/{ws-latency.mjs,ws-latency.js,README.md}
mobile/packages/fadespace_realtime/
  lib/fadespace_realtime.dart
  lib/src/{realtime_event,realtime_latency_monitor,realtime_polling_fallback}.dart  (y cliente previo)
  tool/latency_probe.dart
  test/{realtime_client_test,realtime_latency_monitor_test,realtime_polling_fallback_test}.dart
  pubspec.yaml  ·  README.md
infra/
  docker/php/Dockerfile
  docker/nginx/{default.conf,templates/staging.conf.template}
  supervisor/{supervisord.conf,reverb.conf,README.md}
  env/staging.env.example
compose.yaml  ·  compose.staging.yaml  ·  scripts/deploy-staging.sh
docs/
  runbooks/{deployment-staging.md,realtime-monitoring.md}
  03-tasks.md (v1.7)  ·  04-traceability.md (v2.0)  ·  status/E-08-report.md
  status/evidence/E-08/{latency-probe.json,ws-latency-1000.json,realtime-backend-tests.txt,mobile-tests.txt,infra-validation.txt}
```

---

## 8. Control de cambios del informe

| Versión | Fecha | Cambio |
|---|---|---|
| 1.0 | 2026-12-25 | Informe inicial de E-08: T-201…T-208 implementadas y verificadas en local; evidencia de sonda sintética (40/40, p95 19,293 ms) y carga WebSocket con 5 nodos (1.000 conexiones, 10.000 entregas, p95 42 ms); verificación `composer quality` con Pest 243/1487 y `fadespace_realtime` 16 pruebas; límites explícitos (sin daemon Docker, sin k6, sin *staging* público, T-008 `[~]`). |
