# Runbook — Tiempo real (Laravel Reverb): monitoreo, carga y degradación

**Alcance:** E-08 (T-201…T-208) · RF-27, RF-28, RNF-01, RNF-02, RNF-15, RNF-18, RN-29, ESC-21, ESC-25 ·
**Entorno:** local (Compose o procesos nativos), staging y producción (Docker Compose o Supervisor).

---

## 1. Arquitectura y canales

```text
Navegador / app Flutter
   │  WSS wss://<dominio>/app/{REVERB_APP_KEY}  (protocolo Pusher)
   ▼
Nginx  ── /app/ (WebSocket, sin buffering) ──►  reverb:8080 (una o más réplicas)
                                                   │  Redis Pub/Sub (REVERB_SCALING_ENABLED=true)
Laravel app ── HTTP API Reverb (REVERB_HOST=reverb:8080, firma HMAC) ──►  reverb
```

- **Servicio `reverb`:** en `compose.staging.yaml` usa la misma imagen `fadespace-staging-app` (objetivo
  `production`, con `pcntl`, `posix`, `redis` y `ext-ev` para el bucle de eventos epoll) y el comando
  `php artisan reverb:start --host=0.0.0.0 --port=8080`. Su *healthcheck* consulta `GET /up`
  (`{"health":"OK"}`).
- **Escalado horizontal:** todas las réplicas comparten `REVERB_SCALING_ENABLED=true`,
  `REVERB_SCALING_CHANNEL=reverb`, `REVERB_APP_ID/KEY/SECRET` y el mismo Redis. Nginx resuelve `reverb`
  dinámicamente (`resolver 127.0.0.11`). En `deploy-staging.sh` se usa `REVERB_REPLICAS` (por defecto 1):
  `REVERB_REPLICAS=2 ./scripts/deploy-staging.sh`. Alternativa sin Compose:
  `infra/supervisor/reverb.conf` (un solo proceso por host/puerto).
- **Canales privados tenant-scoped** (`routes/channels.php` + `TenantChannelAuthorizer`):
  - `private-tenant.{tenantId}.admin` — solo administradores activos del tenant.
  - `private-tenant.{tenantId}.barber.{barberId}` — el propio barbero activo o un administrador.
  - `private-tenant.{tenantId}.queue` — personal activo, cliente con token `customer:booking` o
    *display token* válido del tenant.
  - `private-tenant.{tenantId}.availability.{barberId}` — personal activo o cliente con token; el
    *display token* siempre se rechaza.
- **Autenticación de canales:** personal con token Sanctum (`/broadcasting/auth`), cliente con token
  Sanctum de reserva no anonimizado, o *display token* `fsd_...` (hash SHA-256 en `display_devices`,
  revocable, solo lectura). El principal se resuelve con el middleware `realtime.principal`.
- **Eventos y destinatarios:**

| Evento de dominio | Broadcast | Canales |
|---|---|---|
| `AppointmentConfirmed` | `AppointmentConfirmed` | `admin`, `barber.{id}` |
| `AppointmentCancelled` | `AppointmentCancelled` | `admin`, `barber.{id}` |
| `AppointmentRescheduled` | `AppointmentRescheduled` | `admin`, `barber.{id}` |
| `AppointmentStatusChanged` | `AppointmentStatusChanged` | `admin`, `barber.{id}`, `queue`, `availability.{id}` |
| `WalkInQueued` | `WalkInQueued` | `admin`, `barber.{id}`, `queue`, `availability.{id}` |
| `QueueUpdated` | `QueueUpdated` | `queue` (y `barber.{id}` si el evento trae `barberId`) |
| `ChairBlocked` | `ChairBlocked` | `admin`, `queue`, `availability.{id}` |
| `TransactionRegistered` | `TransactionRegistered` | `admin`, `barber.{id}` |

- **Sobre versionado:** todos los broadcasts implementan `ShouldBroadcastNow` y
  `ShouldDispatchAfterCommit`; `broadcastWith()` devuelve
  `{version: 1, emitted_at: "<UTC ms ISO-8601>", tenant_id, data: {...}}`. Los datos personales se
  minimizan (`CustomerDisplayName`: nombre de pila + inicial del apellido, nunca teléfono ni
  `customer_id`); la agenda de personal es la única que añade detalle de cliente.

---

## 2. Monitor sintético de latencia (T-206, RNF-01)

### 2.1 Sonda Dart/Flutter

```bash
# Desde mobile/packages/fadespace_realtime/
dart run tool/latency_probe.dart \
  --url=ws://127.0.0.1:8080 --key=fadespace-local-key \
  --duration=15 --max-p95=200 \
  --output=../../../docs/status/evidence/E-08/latency-probe.json
```

- Se suscribe a `fadespace.probe`, recibe `realtime.probe` y calcula
  `received_at_utc - emitted_at_utc` (mediana, p50, p95, mínimo y máximo).
- `--max-p95=200` devuelve código `2` si `p95 >= 200 ms` (el umbral de RNF-01 es estricto: `< 200 ms`).
- **Windows local:** si el backend publica con `REVERB_HOST=localhost`, la resolución IPv6 de
  `localhost` puede añadir ~200 ms por petición; para medir usar `REVERB_HOST=127.0.0.1` (en
  Docker/Compose el host es `reverb`).

### 2.2 Emisor de eventos de prueba

```bash
# Desde backend/ (mientras la sonda está conectada)
php artisan realtime:probe --count=40 --interval=200
```

Emite `realtime.probe` con `probe_id`, `sequence` y `emitted_at` UTC (microsegundos). Si el broadcaster
falla, termina con código de salida `1` y mensaje `No se pudo emitir: ...`.

### 2.3 Monitor en la app (`RealtimeLatencyMonitor`)

```dart
final latency = RealtimeLatencyMonitor(thresholdMs: 200);
client.events.listen(latency.observe);
// ...
final summary = latency.summary(); // p50_ms, p95_ms, within_threshold, samples
```

- Descarta eventos sin `emitted_at` parseable; `summary()` devuelve `p95_ms: null` si no hay muestras.
- Alerta operativa: `p95_ms >= 200` o ausencia de muestras durante el periodo esperado.

**Evidencia local E-08** (`docs/status/evidence/E-08/latency-probe.json`): 40/40 eventos recibidos,
p50 **5,043 ms**, p95 **19,293 ms**, máx. 20,771 ms (`within_threshold: true`).

---

## 3. Carga WebSocket: 1.000 conexiones (T-207)

### 3.1 Requisitos

- Backend `backend/` con dependencias instaladas y Reverb arrancado.
- Redis accesible por Reverb para el escalado (`REVERB_SCALING_ENABLED=true`).
- Node.js ≥ 22 (harness `ws-latency.mjs`, sin dependencias) o [k6](https://k6.io/) (`ws-latency.js`).

### 3.2 Ejecución local (Windows con varios nodos)

```powershell
# Un proceso Reverb por puerto (8080…8084) con Redis compartido:
$env:REVERB_SCALING_ENABLED='true'
$env:REVERB_SERVER_HOST='127.0.0.1'; $env:REVERB_SERVER_PORT='8080'
$env:REVERB_HOST='127.0.0.1'; $env:REVERB_PORT='8080'; $env:REVERB_SCHEME='http'
php artisan reverb:start --host=127.0.0.1 --port=8080 --debug
# repetir con REVERB_SERVER_PORT/REVERB_PORT 8081…8084

# Desde la raíz del repo, contra los 5 nodos:
node backend/tests/Load/ws-latency.mjs --connections=1000 --events=10 --interval-ms=200 \
  --ws-urls=ws://127.0.0.1:8080,ws://127.0.0.1:8081,ws://127.0.0.1:8082,ws://127.0.0.1:8083,ws://127.0.0.1:8084 \
  --http-url=http://127.0.0.1:8080 --drain-ms=1500 \
  --output=docs/status/evidence/E-08/ws-latency-1000.json
```

> En Windows, PHP NTS usa `stream_select()` y cada proceso Reverb acepta ~253 conexiones (límite de
> 256 *file descriptors*). Por eso se reparten 200 clientes por nodo entre 5 nodos. En Linux/Docker la
> imagen incluye `ext-ev`, por lo que el límite es mucho mayor y puede usarse 1 nodo o réplicas según
> capacidad.

### 3.3 Staging/Linux

```bash
# En el servidor de staging con el stack levantado (o REVERB_REPLICAS=2 ./scripts/deploy-staging.sh):
# usar las URLs internas o publicar temporalmente los puertos de Reverb en loopback y ejecutar el harness
# desde el propio servidor con las credenciales reales de infra/env/staging.env.
node tests/Load/ws-latency.mjs --connections=1000 --events=10 --interval-ms=200 \
  --ws-urls=ws://127.0.0.1:8080[,ws://127.0.0.1:8081] \
  --http-url=http://127.0.0.1:8080 \
  --app-id="$REVERB_APP_ID" --app-key="$REVERB_APP_KEY" --app-secret="$REVERB_APP_SECRET" \
  --output=../docs/status/evidence/E-08/ws-latency-staging.json
```

Variante k6 (si está instalada): `cd backend/tests/Load && CONNECTIONS=1000 EVENTS=10
EMITTER_START_SECONDS=15 WS_URLS=ws://127.0.0.1:8080 K6_SUMMARY_PATH=../../../docs/status/evidence/E-08/ws-latency-k6.json k6 run ws-latency.js`.
El script falla si `ws_latency_ms p(95) >= THRESHOLD_MS` o si no se alcanzan las conexiones suscritas.

**Evidencia local E-08** (`docs/status/evidence/E-08/ws-latency-1000.json`): 1.000/1.000 conexiones
listas en 1.394 ms, 10 eventos, 10.000/10.000 entregas (100 %), p50 18 ms, **p95 42 ms** (< 200 ms),
p99 52 ms, 5 nodos con escalado por Redis. Medición de *loopback* local; falta repetirla en staging
público cuando exista (T-170).

---

## 4. Resincronización tras reconexión (T-205, ESC-21)

Tras reconectar el WebSocket, el cliente debe re-suscribirse y solicitar el *snapshot* REST
correspondiente (respuesta envuelta en `{version, emitted_at, tenant_id, data}`):

| Vista | Endpoint | Auth |
|---|---|---|
| Agenda del barbero | `GET /api/v1/realtime/snapshots/barber/{barber}/agenda?date=YYYY-MM-DD` (`date` opcional) | Token de personal; solo el propio barbero o administrador |
| Fila virtual / TV | `GET /api/v1/realtime/snapshots/queue?date=YYYY-MM-DD` (`date` opcional) | `realtime.principal`: personal, cliente o display token; datos minimizados |
| Disponibilidad | `GET /api/v1/realtime/snapshots/availability?barber_id={id}&service_ids[]={id}&date=YYYY-MM-DD` | Personal o cliente; nunca display token |

- `RealtimeClient` re-suscribe canales automáticamente y `RealtimePollingFallback.onPoll` debe llamar al
  snapshot de la vista activa.
- El *snapshot* de fila ordena primero `in_chair`, luego *walk-ins* por `queue_position` y luego citas
  por hora; nunca incluye teléfono ni identificadores de cliente.

---

## 5. Degradación segura (T-208, RNF-15, ESC-25)

- **Broadcast tolerante a fallos:** `RealtimeBroadcaster` captura cualquier `Throwable` al enviar,
  registra `warning` con `realtime.broadcast_failed` (`event`, `exception`, `message`) y devuelve
  `false`. La transacción de negocio ya confirmada no se revierte: la cita persiste y se audita aunque
  Reverb o Redis estén caídos.
- **Reservas protegidas:** el *locking* de MySQL (`SELECT ... FOR UPDATE` sobre el barbero, con
  revalidación de disponibilidad e idempotencia) no depende de Redis/Reverb para evitar *overbooking*;
  si falla Redis, el *hold* no está disponible, pero la reserva sigue protegida por el *lock*.
- **Sondeo de respaldo en el cliente:** `RealtimePollingFallback` inicia el sondeo cuando el cliente
  está en `disconnected`, `connecting` o `reconnecting`: ejecuta un sondeo inmediato y luego cada
  **15 s**; al volver a `connected` se detiene y se limpia el temporizador. No solapa sondeos lentos,
  notifica errores por `onError` y continúa con el siguiente ciclo; `stop()` es idempotente.
- **Verificación automatizada:** `backend/tests/Integration/Resilience/RedisDownTest.php` (la cita se
  confirma y audita con broadcaster fallando, el segundo intento recibe `409 SLOT_TAKEN`, la fila sigue
  disponible por snapshot y se registra el warning) y
  `mobile/packages/fadespace_realtime/test/realtime_polling_fallback_test.dart` (15 s, pausa/reanudación,
  sin solapamiento, errores).

### Comprobaciones operativas durante un incidente

```bash
# Salud directa de Reverb (desde el host o contenedor)
curl -fsS http://127.0.0.1:8080/up          # esperado: {"health":"OK"}

# Estado y logs del stack
docker compose --env-file infra/env/staging.env -f compose.staging.yaml ps
docker compose --env-file infra/env/staging.env -f compose.staging.yaml logs --tail=200 reverb app nginx

# Redis compartido (si está disponible)
docker compose --env-file infra/env/staging.env -f compose.staging.yaml exec -T redis \
  redis-cli -a "$REDIS_PASSWORD" ping

# Logs de fallo de broadcast en la app
docker compose --env-file infra/env/staging.env -f compose.staging.yaml logs app | grep realtime.broadcast_failed
```

| Síntoma | Causa probable | Acción |
|---|---|---|
| `reverb` no pasa el healthcheck `/up` | Proceso caído, puerto ocupado o Redis inaccesible con escalado activo | Revisar logs de `reverb`; confirmar Redis; reiniciar el servicio (`docker compose ... restart reverb` o `supervisorctl restart fadespace-reverb`) |
| WebSocket no conecta (`/app/` devuelve 502/404) | Nginx sin dependencia de `reverb`, DNS no resuelve `reverb` o Reverb caído | Revisar `nginx` logs y `/app/` proxy; verificar `REVERB_APP_KEY` y que el servicio esté `healthy` |
| Canales privados devuelven 403 en `/broadcasting/auth` | Token de otro tenant, sin `customer:booking`, cliente anonimizado o display token revocado/ajeno | Revisar `channel` y principal; emitir nuevo token o revisar `display_devices.revoked_at` |
| p95 ≥ 200 ms o eventos faltantes | Reverb saturado, un nodo con demasiadas conexiones (Windows), latencia Redis o reloj desincronizado | Revisar carga/CPU, escalar réplicas (`REVERB_REPLICAS`), usar `ext-ev` en Linux y NTP en los hosts |
| `realtime.broadcast_failed` repetido | API HTTP de Reverb inalcanzable desde `app` (`REVERB_HOST/PORT`) o Reverb caído | Confirmar conectividad `app → reverb:8080`; la reserva y el snapshot siguen funcionando; clientes sondean cada 15 s |
| Clientes sin actualizaciones en vivo pero la API responde | WebSocket caído y app sin *fallback* activo | Verificar que la vista use `RealtimePollingFallback` y que los snapshots respondan `200` |

---

## 6. Referencias

- `docs/status/E-08-report.md` — informe de cierre de E-08.
- `docs/runbooks/deployment-staging.md` — despliegue de Reverb, TLS/WSS y réplicas.
- `infra/supervisor/README.md` — alternativa Supervisor y escalado.
- `backend/tests/Load/README.md` — harness de carga WebSocket y de F1.
- `mobile/packages/fadespace_realtime/README.md` — uso del cliente, monitor y sondeo.
