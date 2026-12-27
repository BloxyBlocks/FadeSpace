# FadeSpace — Resumen integral del proyecto

**Fecha de corte:** 2026-12-27  
**Autor del proyecto:** Diego Alejandro Zamora Gallego · **Iniciativa:** Bloxysoft  
**Naturaleza de este documento:** resumen de consulta. **No es fuente de verdad** ni sustituye la documentación SEDD:
las fuentes son [`00-constitucion.md`](../00-constitucion.md), [`01-spec.md`](../01-spec.md),
[`02-plan.md`](../02-plan.md), [`03-tasks.md`](../03-tasks.md), [`04-traceability.md`](../04-traceability.md),
[`05-decisiones-y-pendientes.md`](../05-decisiones-y-pendientes.md), los [ADR](../adr/README.md), los
[runbooks](../runbooks/) y los [informes por épica](../status/).

> **Regla de mantenimiento:** si algo aquí contradice a los documentos fuente, prevalece el documento fuente.
> Las decisiones abiertas (D-01…D-11) y los pendientes (P-01…P-15) son los de
> [`05-decisiones-y-pendientes.md`](../05-decisiones-y-pendientes.md); este resumen solo los recopila.

---

## 1. Qué es FadeSpace

Plataforma SaaS **multi-tenant** de gestión operativa, agendamiento y cobros para barberías locales, con
operación pensada para Colombia (`COP`, `America/Bogota`, `es-CO`, métodos de pago locales y Ley 1581 de 2012).

Tres diferenciadores frente a agendas tradicionales:

1. **Reserva Zero-Login:** el cliente reserva con nombre, teléfono y OTP de 6 dígitos, sin crear cuenta ni contraseña.
2. **Modo Silla:** la app móvil del barbero permite iniciar un servicio con 1 toque y cobrar con ≤ 2 toques.
3. **Control financiero en tiempo real:** comisiones por barbero, caja diaria, cierre de caja y liquidaciones, con
   sincronización en vivo vía Laravel Reverb.

### Objetivos medibles (spec §1)

- Reserva de cliente recurrente en **≤ 15 s**.
- Barbero inicia servicio en **1 toque** y cobra en **≤ 2 toques**.
- **0 reservas dobles** bajo concurrencia (50 solicitudes simultáneas → exactamente 1 éxito).
- Eventos de agenda/fila con **p95 < 200 ms** desde el commit hasta el cliente WebSocket.
- Liquidación de comisiones **exacta al centavo**, sin intervención manual.
- **0 fugas** de datos entre tenants.

### Alcance v1.0

**Incluido:** multi-tenancy aislado con planes; dashboard administrativo web (Livewire/Alpine); reserva Zero-Login
(Blade/Alpine + OTP); *hold* en Redis + *pessimistic locking* en MySQL; app del barbero en Flutter (agenda, Modo
Silla, cobro rápido, bloqueo rápido, métricas diarias); fila virtual y *walk-ins* con Pantalla de TV; tiempo real
con Reverb; motor de comisiones (`percentage`, `fixed_service`, `chair_rental`); cierre de caja y liquidación;
motor de rescate de huecos muertos; notificaciones WhatsApp Business; suscripciones SaaS con *feature gating*;
auditoría de operaciones críticas.

**Excluido de v1.0 (backlog v1.1+):** multi-sucursal (una sede por tenant), inventario y comisiones por productos,
propinas/descuentos/cupones/pagos en línea del cliente, facturación electrónica, app nativa del cliente, panel
*super-admin*, notificaciones *push* nativas, servicios habilitados por barbero, integración con calendarios
externos, lista de espera inteligente y reprogramación automática.

---

## 2. Actores y permisos

| Actor | Autenticación | Uso principal |
|---|---|---|
| **Cliente** | Sin contraseña: nombre + teléfono + OTP; token de alcance limitado `customer:booking` (30 días) | Reservar, consultar/cancelar/reprogramar su cita |
| **Barbero** (`barber`) | Teléfono + contraseña (Sanctum), token `staff` por dispositivo | App Flutter: agenda, Modo Silla, cobro, bloqueos, *walk-ins*, sus métricas |
| **Administrador** (`admin`) | Teléfono/correo + contraseña; sesión web | Dashboard: personal, catálogo, horarios, agenda, caja, auditoría |
| **Pantalla de TV** | *Display token* revocable `fsd_<48 hex>` (solo lectura) | Ver fila, sillas en vivo y espera estimada |
| **Sistema** | Interno | Tareas programadas, expiraciones, rescate de huecos, recordatorios |

Reglas clave de permisos: el barbero no ve la caja de otros ni cambia comisiones (`403`); la TV muestra solo nombre
de pila e inicial (nunca teléfono); el administrador puede todo lo del tenant; el tenant se resuelve por `Host` en
web y por el token en la app; el cliente solo opera sobre sus propias citas.

---

## 3. Requisitos

### 3.1 Requisitos funcionales (RF-01…RF-41)

| Bloque | RF | Contenido |
|---|---|---|
| Tenancy e identidad | RF-01…RF-07 | Aprovisionamiento de tenant por dominio; resolución por dominio y *scope* global; auth de personal con tokens revocables; gestión de barberos y comisiones; catálogo de servicios; configuración del tenant; horarios por barbero y bloqueos programados |
| Reserva Zero-Login | RF-08…RF-17 | Disponibilidad por servicio(s)/barbero/"primer disponible"; *hold* de 180 s; OTP sin contraseña; confirmación con *pessimistic locking*; "Primer disponible"; consulta/cancelación/reprogramación por token; *upsert* de cliente por teléfono; máquina de estados de cita; cancelación/`no_show` por personal; agenda manual del admin |
| App del barbero / Modo Silla | RF-18…RF-22 | Agenda diaria en vivo; "Cliente en Silla" en 1 toque (`confirmed → in_chair`); "Finalizar y Cobrar" con transacción y comisión; bloqueo rápido; métricas diarias del barbero |
| Fila virtual y *walk-ins* | RF-23…RF-26 | Inserción de *walk-in* respetando citas confirmadas; fila con posición y espera recalculada; Pantalla de TV; turno visible en la página web |
| Tiempo real | RF-27, RF-28 | Difusión de eventos por Reverb; reconexión y resincronización con *snapshot* |
| Finanzas | RF-29…RF-33 | Motor de comisiones (3 estrategias); transacciones inmutables con reverso; caja diaria; cierre de caja y liquidación; reportes por periodo y CSV |
| Automatización y monetización | RF-34…RF-37 | Rescate de huecos muertos; notificaciones WhatsApp Business; suscripciones SaaS; *feature gating* y límites por plan |
| Transversales | RF-38…RF-41 | Auditoría con antes/después; dashboard con agenda y KPIs; historial de servicios del cliente; exportación/anonimización de datos (Ley 1581) |

**Estado actual de RF:** implementados y trazados RF-01…RF-17, RF-38 y RF-39 (F1); RF-25, RF-27 y RF-28 tienen base
implementada en E-08 (F2) con pendientes de UI/integración; resto de F2 y F3 pendiente.

### 3.2 Reglas de negocio (RN-01…RN-46) — resumen

- **Tenancy y datos:** `tenant_id` en toda tabla de negocio; ninguna consulta sin *scope* (RN-01); dominio único en
  minúsculas `[a-z0-9-]` de 3–63 caracteres (RN-02); teléfonos E.164 únicos por tenant (RN-03); UTC en
  almacenamiento y `scheduled_date` local (RN-04); baja lógica de usuarios/servicios con historial (RN-05);
  *snapshot* de precio y duración en `appointment_services` (RN-06).
- **Reserva y agenda:** cuadrícula configurable de 5–30 min, por defecto 15 (RN-07); duración ocupada = Σ duraciones
  + mayor *buffer* aplicado una vez (RN-08); sin traslapes con citas activas ni bloqueos (RN-09); dentro de horarios
  y antelaciones mínima/máxima (RN-10, por defecto 30 min / 30 días); un solo *hold* por sesión con TTL 180 s
  (RN-11); el *hold* no es cita (RN-12); confirmación con `SELECT … FOR UPDATE` y revalidación, `409` si conflicto
  (RN-13); "Primer disponible" por franja más temprana y menor carga (RN-14); `Idempotency-Key` en `POST` críticos
  (RN-15); ventana de cancelación por defecto 60 min (RN-16); transiciones válidas (RN-17); `pending` expira a los
  60 min (RN-18); un solo `in_chair` por barbero (RN-19); `no_show` sugerido tras gracia de 15 min y confirmado
  manualmente (RN-20); bloqueo rápido 15/30/60 min sin traslapar citas (RN-21).
- **Zero-Login:** OTP de 6 dígitos, 5 min, *hash* en Redis, máximo 5 intentos (RN-22); máximo 3 envíos/hora por
  teléfono y 10/hora por IP (RN-23); token de cliente solo sobre sus citas, dispositivo recordado 30 días (RN-24);
  consentimiento de datos obligatorio y *opt-in* WhatsApp separado y opcional (RN-25).
- **Walk-ins y fila:** cita con `is_walk_in = true` y `queue_position` (RN-26); FIFO, entra solo si cabe completo sin
  traslapar (RN-27); espera recalculada en cada cambio (RN-28); TV solo nombre de pila + inicial, token de solo
  lectura revocable (RN-29).
- **Finanzas:** cobro solo desde `in_chair`, atómico con cita `completed` y `visits_count++` (RN-30);
  `total_amount = barber_amount + shop_amount` (RN-31); redondeo *half-up* (RN-32); `percentage` (RN-33),
  `fixed_service` = mínimo entre total y tarifa × n.º servicios (RN-34), `chair_rental` retiene todo y descuenta el
  alquiler diario una vez en el cierre (RN-35); *snapshot* de regla en cada transacción (RN-36); transacciones no
  se editan ni borran, se revierten con montos negativos (RN-37); cierre de caja congela (`settled_at`) y es
  irreversible (RN-38); efectivo esperado vs. contado (RN-39); métodos configurables `cash`, `nequi`, `daviplata`,
  `transfer`, `card` (RN-40).
- **Automatización, planes y auditoría:** rescate solo con *opt-in*, ciclo ±3 días, hueco suficiente y máx. 1
  oferta/semana (RN-41); primera aceptación gana usando *hold* + *lock* (RN-42); ventana 7:00–21:00 y *opt-out*
  (RN-43); `free_chair` = 1 barbero activo (RN-44); tenant `suspended` conserva datos pero no reserva ni cobra
  (RN-45); eventos auditables definidos (RN-46).

### 3.3 Requisitos no funcionales (RNF-01…RNF-20)

| RNF | Requisito | Estado al 2026-12-27 |
|---|---|---|
| 01 | Latencia WebSocket commit → cliente **p95 < 200 ms** | Cumple en local (E-08: p95 19,293 ms en sonda; 42 ms en carga); falta *staging* y dispositivo real |
| 02 | Disponibilidad p95 < 300 ms; confirmación p95 < 600 ms; carga de referencia 200 tenants / 1.000 WS | Cumple en local (E-07: 84,93 ms y 413,79 ms; E-08: 1.000 conexiones); falta *staging* |
| 03 | Cero overbooking ante 50 solicitudes simultáneas | Validado en local con MySQL 8.4.3/Redis reales (1×201, 49×409, 1 cita); falta *staging* |
| 04 | Cero fugas entre tenants con suite automatizada | Cumple (E-02, ampliado a canales en E-08) |
| 05 | Disponibilidad ≥ 99,5 % mensual | Parcial: artefactos de despliegue/monitoreo listos; falta *staging* real |
| 06 | Página de reserva ≤ 250 KB y TTI ≤ 3 s en 3G rápida; reserva recurrente ≤ 15 s | Parcial: Lighthouse CI (113.281 B; TTI ≤ 1,57 s) y E2E (2.079 ms); falta WebPageTest real |
| 07 | Modo Silla: 1 toque iniciar, ≤ 2 cobrar, respuesta < 100 ms, objetivos ≥ 48 dp | Pendiente (E-10) |
| 08 | Mobile-first desde 360 px; Android 8+ / iOS 15+ | En curso (layout del dashboard; checklist en T-343) |
| 09 | Accesibilidad WCAG 2.1 AA y escala de texto 1,3× | Pendiente de checklist manual (T-343) |
| 10 | TLS/WSS, OWASP ASVS 2 básico, *rate limiting*, contraseñas seguras, sin PII en logs | En curso (login/throttle/logs enmascarados; ASVS en T-342) |
| 11 | Privacidad Ley 1581: consentimiento, minimización, supresión | Pendiente de política y anonimización (D-10, T-341) |
| 12 | Logs JSON con `tenant_id`/`request_id`, métricas y alertas | En curso (base F0 + monitor sintético E-08; alertas externas en T-170/T-344) |
| 13 | PSR-12, Larastan 8, `flutter analyze` limpio, cobertura ≥ 80 % PHP y ≥ 70 % Flutter | Calidad en verde; cobertura formal pendiente (P-11) |
| 14 | Sin N+1; índices compuestos | En curso (`preventLazyLoading` e índices; `EXPLAIN` formal pendiente) |
| 15 | Degradación segura sin Redis: locking MySQL + sondeo cada 15 s | Cumple en local (fallo simulado y sondeo); falta E2E con Redis caído real |
| 16 | Español Colombia, `COP`, `America/Bogota` configurables | En curso (defaults y configuración validados; l10n móvil) |
| 17 | Respaldo diario MySQL, retención 30 días, RPO ≤ 24 h (1 h con *binlog*), RTO ≤ 4 h | Parcial: scripts y simulacro local (18 tablas/3.847 filas/0 discrepancias); falta VPS, copia externa y PITR |
| 18 | Escalabilidad horizontal: app *stateless*, Redis, Reverb escalado con Redis | Cumple en local (Compose, Reverb con 2 y 5 nodos); falta build/despliegue real |
| 19 | API `/api/v1` versionada y versión mínima de app móvil (`X-Client-Version`) | Pendiente (T-221, T-345) |
| 20 | Migraciones retrocompatibles (expandir → contraer) | En curso (previsto en CI/runbook) |

### 3.4 Escenarios Gherkin (ESC-01…ESC-26)

- **F1 — verificados en local (11):** ESC-01 reserva Zero-Login, ESC-02 *hold* bloquea, ESC-03 *hold* expira,
  ESC-04 concurrencia sin overbooking, ESC-05 OTP inválido/vencido, ESC-06 primer disponible, ESC-07 aislamiento
  multi-tenant, ESC-18 cancelación en ventana, ESC-22 permisos por rol, ESC-23 límite de envíos OTP, ESC-24
  transición inválida.
- **F2 — parciales (3):** ESC-14 Pantalla de TV (canal, *display token* y *payloads* minimizados probados; falta
  vista), ESC-21 reconexión/resincronización (*snapshots* y cliente realtime listos; falta integración en app),
  ESC-25 Redis no disponible (fallo simulado + sondeo; falta E2E real).
- **F2 — pendientes (8):** ESC-08, ESC-09, ESC-10, ESC-12, ESC-13, ESC-15, ESC-16, ESC-26.
- **F3 — pendientes (4):** ESC-11, ESC-17, ESC-19, ESC-20.

**Puerta G3 de F1:** la verificación técnica está completa en local, pero **la aprobación humana está pendiente**
(T-172 `[~]`, D-01).

---

## 4. Modelo de datos (spec §8)

MySQL 8, esquema compartido, `tenant_id CHAR(36)` (UUID) como FK en todas las tablas de negocio.

### 4.1 Entidades núcleo

| Tabla | Propósito y campos clave |
|---|---|
| `tenants` | `id` UUID, `domain` único, `business_name`, `subscription_plan` (`free_chair`, `pro_barbershop`, `enterprise`), `status` (`active`, `suspended`), `settings` JSON |
| `users` | Administradores y barberos: `tenant_id`, `phone` E.164, `role`, `commission_type`, `commission_rate`, `is_active`, `last_login_at`; `UNIQUE(tenant_id, phone)` |
| `customers` | Cliente por tenant: `phone` E.164, `visits_count`, `last_visit_at`, `preferred_barber_id`, `notes`, `whatsapp_opt_in`, `opt_in_at`, `anonymized_at`; `UNIQUE(tenant_id, phone)` |
| `services` | `name`, `price DECIMAL(10,2)`, `duration_minutes`, `buffer_minutes`, `is_active`; índice `(tenant_id, is_active)` |
| `appointments` | `booking_reference` único por tenant, `barber_id`, `customer_id`, `status`, `scheduled_date` local, `scheduled_start/end` UTC, `buffer_minutes`, `actual_start/end`, `is_walk_in`, `queue_position`, `total_price`, `source` (`web`, `barber_app`, `admin`, `rescue`), `cancelled_at/by/reason`; índices `(tenant_id, barber_id, scheduled_date, status)` obligatorio, `(tenant_id, customer_id, scheduled_start)`, `(tenant_id, status, scheduled_start)` |
| `appointment_services` | Pivote con *snapshot*: `service_name`, `price`, `duration_minutes`, `buffer_minutes`, `position` (sustituye a `appointments.service_id`) |
| `transactions` | Solo inserción: `kind` (`payment`, `reversal`), `reverses_transaction_id`, `payment_method`, `total_amount`, `barber_amount`, `shop_amount`, `commission_type`, `commission_rate`, `idempotency_key` único por tenant, `cash_closing_id`, `settled_at`, `created_by`; índices `(tenant_id, barber_id, created_at)`, `(tenant_id, settled_at)` |

### 4.2 Entidades de soporte

`barber_schedules` (franjas semanales por barbero, varias por día), `time_blocks` (UTC, motivos `quick_block`,
`lunch`, `personal`, `vacation`, `other`), `audit_logs` (actor, acción, entidad, `before`/`after` JSON, IP),
`display_devices` (nombre, `token_hash`, `last_seen_at`, `revoked_at`; base creada en E-08/T-204),
`cash_closings`, `cash_closing_barbers`, `gap_offers`, `notification_logs`, `subscriptions`, `tenant_addons`,
`personal_access_tokens` (Sanctum).

### 4.3 Estados de la cita

```text
pending ──► confirmed ──► in_chair ──► completed
   │            │
   └──► cancelled◄┘
                └──► no_show
```

Transiciones válidas: `pending → confirmed|cancelled`, `confirmed → in_chair|cancelled|no_show`,
`in_chair → completed`; cualquier otra devuelve `INVALID_STATUS_TRANSITION` (409).

### 4.4 Motor de comisiones

- `percentage`: `barber = total × rate / 100`; `shop = total − barber`.
- `fixed_service`: `barber = min(total, rate × n.º servicios)`; `shop = total − barber`.
- `chair_rental`: `barber = total`, `shop = 0`; el alquiler diario (`rate`) se descuenta en el cierre de caja.
- Redondeo *half-up* a 2 decimales con `Money` (`bcmath`); invariante `total = barber + shop`; regla congelada en
  cada transacción.

### 4.5 Concurrencia de reservas (ADR-003)

1. **Capa 1 — *hold* en Redis:** script Lua atómico que comprueba *holds* y conflictos, crea
   `t:{tenantId}:hold:{holdId}` con TTL 180 s y lo indexa en `t:{tenantId}:holds:{barberId}:{date}`. Sustituye el
   *hold* previo de la sesión. Sin Redis se usa `CacheSlotHoldStore` de respaldo en pruebas.
2. **Capa 2 — mutex MySQL:** `SELECT … FOR UPDATE` sobre la fila del barbero como **primera lectura** de la
   transacción (clave en InnoDB `REPEATABLE READ`), revalidación de disponibilidad y traslapes, inserción de cita y
   servicios, consumo del *hold*, auditoría y evento después del commit. Conflicto → `409 SLOT_TAKEN`.

---

## 5. Arquitectura

### 5.1 Visión general

Monolito modular Laravel con API REST `/api/v1` y WebSocket Reverb; clientes: dashboard web (Livewire + Alpine),
app del barbero (Flutter), página de reserva pública (Blade + Alpine) y Pantalla de TV (Blade + Alpine, F2).

```text
Dashboard (Livewire) · App Flutter · Reserva web (Blade/Alpine) · TV (Blade/Alpine)
                                  │ HTTPS / WSS
             Nginx (TLS) → PHP-FPM (Laravel: API, Livewire, rutas públicas)
             Laravel Reverb (WebSockets) · Scheduler · colas/Redis
                       │                                   │
                  MySQL 8 (datos, locks)             Redis 7 (holds, OTP, caché, colas, Pub/Sub)
                       │
        Servicios externos: Twilio SMS (OTP), WhatsApp Cloud API (F3), pasarela de pagos (F3)
```

**Flujo de una mutación crítica:** `Request → ResolveTenant → Auth/Policy → FormRequest → UseCase (Application) →
DB::transaction (lockForUpdate → reglas de dominio → persistir → auditar) → afterCommit → evento/broadcast/job →
JsonResource`.

**Capas (C-07):** `Domain` (PHP puro, sin `Illuminate`, tiempo vía `Clock`), `Application` (casos de uso,
transacciones, puertos), `Infrastructure` (Eloquent, Redis, Reverb, SMS/WhatsApp, pagos), `Http/Livewire/Console`
(interfaces delgadas). Verificado con pruebas de arquitectura (`tests/Architecture/LayersTest.php`).

### 5.2 Multi-tenancy y seguridad

- Esquema compartido, `BelongsToTenant` + `TenantScope` *fail-closed* y asignación automática de `tenant_id`
  (nunca *fillable*; el `tenant_id` enviado por el cliente se ignora).
- `ResolveTenant` resuelve **solo** desde `Host` y cachea `tenant:domain:{domain}`; `EnsureTenantActive` responde
  `TENANT_SUSPENDED`/`TENANT_NOT_FOUND`; `TenantContext` *scoped* y `TenantAwareJob` restauran contexto en colas.
- Redis con prefijo obligatorio `t:{tenantId}:` para claves y *locks* (`TenantCache`).
- **Sanctum:** personal con *ability* `staff` (TTL 90 días, revocación de dispositivos, *throttle* 5/min por
  tenant+IP+teléfono), cliente con `customer:booking` (30 días), sesión web para el dashboard, *display token* para
  TV; token ligado al tenant (`403 TENANT_MISMATCH` si no coincide).
- **Observabilidad:** `RequestContext` (`request_id`, `tenant_id`), logs JSON con enmascarado de teléfonos,
  `GET /api/v1/health`; auditoría transaccional en `audit_logs`.
- **PII:** TV y vistas públicas usan `CustomerDisplayName` (nombre de pila + inicial); logs sin PII; consentimiento
  y *opt-in* registrados por `CustomerResolver`.

### 5.3 API y superficies web

**API pública `/api/v1/public` (tenant por `Host`):** `availability`, `holds` (POST/DELETE), `otp/request` (202),
`otp/verify` (201), `appointments` (POST con `Idempotency-Key`), `customer/appointments` (GET, GET/{id}, cancel,
reschedule).

**API de personal `/api/v1/admin` y `/api/v1/barber`:** auth (`login`, `logout`, `me`, `devices`), barberos,
servicios, horarios, bloqueos, configuración (`GET/PATCH /admin/settings`), agenda y citas (crear, cancelar,
no-show, sugerencias), métricas del barbero (F2), caja (F2), etc.

**Tiempo real `/api/v1/realtime/snapshots`:** `barber/{barber}/agenda`, `queue`, `availability`.

**Dashboard web (E-05, ADR-011):** rutas `/login`, `/logout`, `/dashboard`, `/agenda`, `/barberos`, `/servicios`,
`/horarios`, `/configuracion`, `/auditoria`; componentes Livewire de página completa que delegan en los casos de
uso existentes; KPIs con `DailyMetricsCalculator`; layout responsive con menú colapsable.

**Página pública (E-06, ADR-005):** `/reservar` (servicio(s) → barbero/"Primer disponible" → fecha/franja → *hold*
con cuenta regresiva → datos/OTP → confirmación) y `/mi-cita` (ver, cancelar, reprogramar; dispositivo recordado
omite OTP). Blade + Alpine + CSS propio, tokens de marca, sin framework de UI ni CDN, HTML crítico en línea
(≤ 14 KB gzip / ≤ 40 KB crudo), sesión de cliente en `localStorage fadespace.customer.session.v1` y sesión de
reserva en `sessionStorage fadespace.booking.session.v1`. Errores de dominio traducidos en
`resources/js/booking/errors.js`.

**Configuración del tenant (`tenants.settings`):** `timezone`, `currency`, `locale`, `slot_grid_minutes`,
`min_advance_minutes`, `max_advance_days`, `cancel_window_minutes`, `grace_minutes`, `payment_methods`,
`business_hours` (7 días), `brand` (`#RRGGBB`).

### 5.4 Tiempo real (E-08, spec §8.13)

- **Transporte:** Laravel Reverb (protocolo Pusher), escalado horizontal con Redis Pub/Sub
  (`REVERB_SCALING_ENABLED=true`), publicación local en `ws://localhost:8080` y WSS en
  `wss://<dominio>/app/` en staging; healthcheck `/up`; Supervisor o réplicas Compose (`REVERB_REPLICAS`).
- **Canales privados tenant-scoped** (`routes/channels.php` + `TenantChannelAuthorizer`, *fail-closed*):
  `tenant.{id}.admin`, `tenant.{id}.barber.{id}`, `tenant.{id}.queue`, `tenant.{id}.availability.{id}`.
- **Principal:** middleware `realtime.principal`: sesión/token Sanctum (personal o cliente `customer:booking` no
  anonimizado) o *display token* `fsd_<48 hex>` en `X-Display-Token`, `display_token` o `Bearer`; se guarda solo
  hash SHA-256 en `display_devices`, con revocación y `last_used_at`; se emite con
  `php artisan realtime:display-token <tenant-uuid|dominio> --name=...`.
- **Broadcasts:** 8 eventos `ShouldBroadcastNow` + `ShouldDispatchAfterCommit` con sobre
  `{version: 1, emitted_at (UTC ISO-8601 ms), tenant_id, data}`: `AppointmentConfirmed`, `AppointmentCancelled`,
  `AppointmentRescheduled`, `AppointmentStatusChanged`, `WalkInQueued`, `QueueUpdated`, `ChairBlocked`,
  `TransactionRegistered`. Datos minimizados en sala.
- **Snapshots REST:** agenda del barbero (solo personal; 403 a otro barbero), fila (`queue`, orden `in_chair` →
  *walk-ins* → citas, mínimos datos), disponibilidad (personal/cliente, nunca *display token*).
- **Degradación segura:** `RealtimeBroadcaster` captura fallos, registra `realtime.broadcast_failed` y no revierte la
  operación; la protección sigue en el locking MySQL. `RealtimePollingFallback` en Flutter sondea de inmediato y
  cada 15 s mientras no hay conexión, sin solaparse.
- **Monitor de latencia:** `php artisan realtime:probe --count=40 --interval=200` publica en `fadespace.probe`;
  `RealtimeLatencyMonitor` / `tool/latency_probe.dart --max-p95=200` calcula p50/p95 y devuelve salida 2 si
  p95 ≥ 200 ms.
- **Cliente Flutter:** `mobile/packages/fadespace_realtime` (ADR-004), WebSocket propio sobre
  `web_socket_channel`, reconexión, resincronización y *fallback* de sondeo; 16 pruebas.

### 5.5 Móvil (Flutter)

Monorepo gestionado con Melos 8.10.1 y *pub workspaces*, **5 paquetes** tras CC-03 (el cliente ya no usa Flutter):

| Paquete | Rol |
|---|---|
| `apps/barber_app` | App del barbero: Modo Silla, agenda en vivo, cobro, ganancias, ajustes |
| `packages/fadespace_core` | Modelos, `Money`, errores de dominio, constantes |
| `packages/fadespace_api` | Cliente HTTP con `dio`: tenant, token, `Idempotency-Key`, reintentos, errores |
| `packages/fadespace_realtime` | Cliente WebSocket Reverb/Pusher, reconexión, latencia, sondeo |
| `packages/fadespace_ui` | Tema Material 3, tokens, componentes (48 dp, 360 px, Modo Silla) |

Estado/navegación: Riverpod 3 + `go_router` 18 con `StatefulShellRoute` (ADR-007); l10n `es`/`es_CO`; análisis
`very_good_analysis` 11. La app del barbero está en *scaffold* (E-10 pendiente).

---

## 6. Stack y herramientas

### Backend (`backend/`)

| Componente | Versión / detalle |
|---|---|
| PHP | `^8.4` (en desarrollo local 8.4.12; CI PHP 8.4 con `bcmath, intl, pdo_mysql, pdo_sqlite, sodium, sqlite3, zip`) |
| Laravel | `^13.17` (lock/base 13.42.0 según ADR-010) |
| Laravel Reverb | `^1.13` (actualizado a 1.15.0 en E-07 por seguridad) |
| Laravel Sanctum | `^4.5` |
| Livewire | `^4.4` (dashboard, ADR-011) |
| `predis/predis` | `^3.7` (actualizado a 3.8.2 en E-08) |
| Tinker | `^3.0` |
| Pest / PHPUnit | Pest `^5.3`, `pest-plugin-laravel` `^5.0`, PHPUnit `^13.3.6` |
| Larastan / Pint | Larastan `^3.15` nivel 8; Pint `^1.27` PSR-12 + `strict_types`, `strict_comparison`, `ordered_imports`, `no_unused_imports` |
| Frontend de reserva | Vite `^8.0.0`, Tailwind CSS `^4.0.0` (`@tailwindcss/vite`), Alpine.js `^3.17.6` |
| E2E / rendimiento | Playwright `^1.66.0`, Lighthouse CI (`@lhci/cli`) `^0.17.0` |
| Carga | k6 (scripts en `backend/tests/Load`), harness Node `ws-latency.mjs` |

### Móvil (`mobile/`)

Flutter 3.50 (Dart `^3.14`), Melos 8.10.1, `very_good_analysis` 11.0.0, `flutter_riverpod` 3.5.0,
`go_router` 18.1.4, `dio` 5.11.1, `web_socket_channel` 3.0.3, `intl` 0.20.3, `material_ui` 1.11.0 /
`cupertino_ui` 1.1.6 (Flutter 3.50 deprecó `package:flutter/material.dart`, ADR-010).

### Base de datos, caché y colas

MySQL 8.4 y Redis 7 (Compose local con Mailpit `axllent/mailpit:v1.21`; staging con `mysql:8.4` y
`redis:7-alpine` en red interna). Claves Redis principales: `t:{tid}:hold:{holdId}` (180 s),
`t:{tid}:holds:{barberId}:{date}`, `t:{tid}:hold:session:{sessionId}`, `t:{tid}:otp:{phone}` (300 s),
`t:{tid}:otp:rate:{phone}`, `rl:otp:ip:{ip}`, `t:{tid}:catalog` (1 h, invalidación explícita),
`t:{tid}:settings`, `t:{tid}:barber:{id}:schedule`, `t:{tid}:queue:{date}`, `idem:{tid}:{key}` (24 h),
`tenant:domain:{domain}` (10 min). La disponibilidad no se cachea. Allowlist explícita en `config/cache.php`
para clases serializables de Redis.

### CI/CD, entornos y operación

- **CI:** `.github/workflows/ci.yml`, 4 jobs en `push`/`pull_request` contra `main`: `backend`, `booking-web`,
  `mobile`, `infra`. Versiones fijadas: Node 24, Flutter 3.50.0, Melos 8.10.1, PHP 8.4.
- **Protección de `main`:** `infra/github/branch-protection.json` + `scripts/apply-branch-protection.ps1`;
  4 checks obligatorios, *strict*, `enforce_admins`, sin *force push* ni borrado, historial lineal, conversaciones
  resueltas, 0 aprobaciones mientras haya un solo *maintainer*.
- **Docker local (`compose.yaml`):** 6 servicios `app`, `nginx` (8000), `reverb` (8080), `mysql` (3306),
  `redis` (6379), `mailpit` (1025/8025), con *healthchecks* y volúmenes.
- **Staging/producción (ADR-009):** VPS Linux (Ubuntu 24.04 LTS recomendado), Docker Engine + Compose v2,
  `compose.staging.yaml` con `app`, `scheduler`, `reverb`, `nginx` (único con 80/443 y TLS Let's Encrypt),
  `mysql:8.4`, `redis:7-alpine`, `certbot` (perfil `tools`); imágenes multi-etapa con `ext-ev`; `deploy-staging.sh`
  (etiqueta por SHA, migraciones `--force`, `optimize`, healthcheck), `renew-tls.sh` con *timer* systemd,
  `backup-mysql.sh`/`restore-mysql.sh`/`verify-backup-restore.sh` con `.sha256`, retención 30 días, copia externa
  `rclone` opcional y `BACKUP_MODE=docker|native`, *timers* systemd de respaldo y renovación TLS.
- **Staging exige OTP real:** `deploy-staging.sh` exige `BOOKING_OTP_CHANNEL=sms`, `BOOKING_OTP_DEBUG=false` y
  credenciales Twilio reales; rechaza OTP solo en logs o expuesto en la UI.
- **Repositorio:** `BloxyBlocks/FadeSpace` (público). Ramas `main` (protegida), `develop`,
  `feature/T-xxx-descripcion`; commits convencionales.

---

## 7. Fases, épicas y estado

| Fase | Épicas | Criterio de salida | Estado al 2026-12-27 |
|---|---|---|---|
| **F0 — Cimientos** | E-01 | G1 y G2 aprobadas; *spikes* resueltos; CI verde | **Cerrada** (G1/G2 2026-11-17; T-100 validado en entorno real) |
| **F1 — MVP Core** | E-02…E-07 | Tenant de prueba reserva de punta a punta sin overbooking; suite de aislamiento y concurrencia en verde; G3 | **Implementada y verificada en local**; PR #4 fusionado en `main` el 2026-12-27 (`46d6953`); faltan G3 humana, *staging* público, T-164 y T-008 |
| **F2 — Tiempo real y movilidad** | E-08…E-12 | Silla → cobro → TV con p95 < 200 ms; app en distribución interna | **En curso:** E-08 implementada en local; E-09, E-10, E-11, E-12 pendientes |
| **F3 — Automatización y monetización** | E-13…E-17 | ESC-11/17/19/20 verificados; suscripciones cobrando; G4 | **Pendiente** |

### 7.1 Épicas F0/F1 detalle

| Épica | Fecha | Estado | Entregables principales |
|---|---|---|---|
| **E-01** Fundaciones, documentación y plataforma | 2026-11-17 | Cerrada | Constitución, spec, plan, tareas/trazabilidad, scaffold Laravel 13/PHP 8.4, pruebas de arquitectura, Compose local, CI + protección, scaffold Flutter/Melos, ADR iniciales, observabilidad base, T-100 (validación real) |
| **E-02** Multi-tenancy e identidad | 2026-11-23 | Cerrada | `TenantScope`/`TenantContext`/`TenantCache`, `tenant:create`, auth de personal Sanctum con revocación, policies por rol, suite de aislamiento, gestión de barberos con `PlanGate`; CC-03 elimina `client_pwa` |
| **E-03** Catálogo, horarios y configuración | 2026-12-02 | Cerrada | Servicios con caché `t:{tid}:catalog`, `TenantSettings` validado (horario, marca, cuadrícula, antelaciones, ventana, gracia, métodos), horarios semanales multi-franja, bloqueos UTC, *seed* demo idempotente (`demo.fadespace.test`) |
| **E-04** Disponibilidad y reserva Zero-Login | 2026-12-04 | Cerrada | `AvailabilityCalculator`/`SlotGrid`, `FirstAvailableSelector`, *holds* Lua con TTL 180 s, OTP hasheado + límites, token cliente 30 días, `ConfirmAppointment` con lock/idempotencia/auditoría/evento, cancelación/reprogramación, `no_show`, expiración de `pending`, auditoría |
| **E-05** Dashboard administrativo | 2026-12-15 | Cerrada | Login web, layout responsive, CRUD de barberos/servicios/horarios/configuración, agenda por silla (crear/mover/cancelar), KPIs del día, auditoría filtrable; ADR-011 + CC-06 |
| **E-06** Página de reserva del cliente | 2026-12-17 | Cerrada con **T-164 parcial** | `/reservar` y `/mi-cita` Blade/Alpine, tema y tokens, flujo completo con *hold*/OTP/confirmación idempotente, dispositivo recordado, E2E Playwright 3/3 (reserva recurrente 2.079 ms), Lighthouse CI (113.281 B, TTI 1,42–1,57 s); falta WebPageTest real o dispensa (D-05) |
| **E-07** Release F1 | 2026-12-19 | T-171 `[x]`; **T-170/T-172 `[~]`** | ADR-009, `compose.staging.yaml`, Dockerfiles, scripts de despliegue/TLS/respaldo, *timers* systemd, runbooks; pruebas de carga k6 (disponibilidad p95 84,93 ms; confirmación p95 413,79 ms) y carrera 50-way sobre MySQL 8.4.3/Redis (1×201/49×409/1 cita); simulacro de respaldo (104.807 B, 18 tablas, 3.847 filas, 0 discrepancias); verificación Gherkin F1 completa; faltan VPS/*staging* real y firma humana de G3 |

### 7.2 Épica F2 en curso

| Épica | Estado | Detalle |
|---|---|---|
| **E-08** Tiempo real (Reverb) | **T-201…T-208 `[x]` en local (2026-12-25)** | Reverb con escalado Redis y healthcheck `/up`, Supervisor, canales tenant-scoped, 8 broadcasts `afterCommit` versionados, *display token* y `realtime.principal`, snapshots REST, monitor sintético (p95 19,293 ms; 40/40 eventos), carga 1.000 conexiones (10.000/10.000 entregas, p95 42 ms), degradación segura con sondeo 15 s; `fadespace_realtime` con 16 pruebas |
| **E-09** Motor de comisiones y transacciones | Pendiente (T-210…T-215) | `transactions` solo inserción, `CommissionEngine` y 3 estrategias, `RegisterTransaction`, `ReverseTransaction`, `GetCashSummary`, caja diaria en dashboard |
| **E-10** App del barbero (Modo Silla) | Pendiente (T-220…T-229) | Scaffold, login con almacenamiento seguro y `X-Client-Version`, agenda en vivo, `StartService`/"Cliente en Silla", `CompleteAndCharge`/"Finalizar y Cobrar", bloqueo rápido, métricas, resiliencia con *snapshots*, distribución interna |
| **E-11** Walk-ins, fila virtual y TV | Pendiente (T-240…T-249); T-243 `[~]` | Algoritmo `WalkInPlacer`/`WaitTimeEstimator`, `AddWalkIn`, `RecalculateQueue`, gestión de *display devices*, Pantalla de TV (Blade+Alpine+Echo), diálogo *walk-in*, página "mi turno", sugerencia `no_show` visual |
| **E-12** Release F2 | Pendiente (T-250, T-251) | E2E integrado silla → cobro → TV → caja; verificación Gherkin F2 y G3 de F2 |

### 7.3 Épicas F3 pendientes

- **E-13** Rescate de huecos (T-301…T-307), **E-14** Notificaciones WhatsApp (T-310…T-315), **E-15** Cierre de caja
  y liquidación avanzada (T-320…T-325), **E-16** Suscripciones SaaS (T-330…T-334; requiere D-08 y D-09),
  **E-17** Privacidad, calidad y convergencia (T-340…T-346; requiere D-10 y D-11).

### 7.4 Hitos e histórico de calidad

| Fecha | Hito | Evidencia de calidad |
|---|---|---|
| 2026-11-14 | ADR-001…007 y 010; *spikes* T-008 y T-009 | T-008: 40/40 eventos, p50 17,808 ms, p95 18,820 ms (loopback); T-009: primera carga Flutter Web 2,32 MB > 2 MB, FCP 4,67 s |
| 2026-11-17 | G1/G2 aprobadas; F0/E-01 cerrada; T-100 | CI remoto verde (run `44215818457`); protección de `main` con 3 checks; PR #1 y #2 fusionados con *squash*; Pest 14 pruebas iniciales (F0) |
| 2026-11-23 | E-02 cerrada | Pest 63 / 251 |
| 2026-12-02 | E-03 cerrada | Pest 95 / 432 |
| 2026-12-04 | E-04 cerrada | Pest 167 / 882 |
| 2026-12-15 | E-05 cerrada; ADR-011 | Pest 204 / 1.035 |
| 2026-12-17 | E-06 cerrada (T-164 `[~]`) | Pest 211 / 1.130; Playwright 3/3; Lighthouse 3/3 |
| 2026-12-19 | E-07 (T-171 `[x]`; T-170/T-172 `[~]`); ADR-009 | Pest 211 / 1.130; k6 disponibilidad p95 84,93 ms, confirmación p95 413,79 ms; carrera 50-way 1×201/49×409/1 cita; simulacro respaldo OK |
| 2026-12-25 | E-08 implementada en local | Pest **243 / 1.487**; subconjunto Realtime+Resilience 32 / 357; `fadespace_realtime` 16 pruebas; `flutter analyze` limpio; sonda p95 19,293 ms; carga WS p95 42 ms |
| 2026-12-27 | Registro de decisiones/pendientes y consistencia SEDD; PR #4 verde y fusionado con *squash* | `composer quality` verde (Pint, PHPStan 8, `composer audit --locked` limpio, Pest 243/1.487); móvil: `dart format` sin cambios, `flutter analyze` limpio, **35 pruebas** en 5 paquetes/apps (core 7, api 6, realtime 16, barber_app 2, ui 4); CI remoto PR #4: 4 jobs verdes (run `52164699638`); protección de `main` reaplicada con 4 checks; PR #4 fusionado en `main` (`46d6953`), D-06 y P-01 cerrados |

Notas de seguridad de dependencias: actualizaciones por avisos de `league/commonmark` 2.10.12 → 2.11.5 y
`predis/predis` 3.8.1 → 3.8.2 (2026-12-22/25), y `nesbot/carbon` 3.15.2 → 3.17.0 y `symfony/translation`
8.2.1 → 8.2.2 (2026-12-27), dejando la auditoría limpia. En E-06 se actualizaron `guzzlehttp/guzzle`,
`guzzlehttp/psr7` y `symfony/*`; en E-07, `laravel/reverb` 1.13.0 → 1.15.0.

---

## 8. Decisiones de arquitectura (ADR)

| ADR | Decisión | Estado |
|---|---|---|
| [ADR-001](../adr/ADR-001-multi-tenant-strategy.md) | Esquema compartido con `tenant_id` + `TenantScope` global *fail-closed* | Aceptado |
| [ADR-002](../adr/ADR-002-authentication.md) | Sanctum: tokens de personal, token de cliente `customer:booking`, sesión web y *display token* de TV | Aceptado |
| [ADR-003](../adr/ADR-003-booking-locking.md) | *Hold* atómico en Redis (Lua) + mutex MySQL por barbero (`SELECT … FOR UPDATE`) con revalidación | Aceptado |
| [ADR-004](../adr/ADR-004-realtime-client.md) | Cliente WebSocket propio sobre `web_socket_channel` (protocolo Pusher) en `fadespace_realtime` | Aceptado |
| [ADR-005](../adr/ADR-005-client-booking-frontend.md) | Página de reserva liviana Blade/Alpine; Flutter Web descartado (solo app del barbero) | Aceptado (ratificado 2026-11-14; aplicado 2026-11-17; CC-03 2026-11-23) |
| [ADR-006](../adr/ADR-006-otp-provider.md) | OTP por SMS con Twilio en F1 detrás de `OtpChannel`; WhatsApp Cloud API en F3 | Aceptado en G2 (2026-11-17) |
| [ADR-007](../adr/ADR-007-flutter-state-navigation.md) | Riverpod 3 + `go_router` 18 con `StatefulShellRoute` | Aceptado |
| [ADR-008](../adr/README.md) | Pasarela de pagos para suscripciones | **No escrito** — requiere D-08 antes de T-331 |
| [ADR-009](../adr/ADR-009-deployment-hosting.md) | VPS Linux + Docker Compose, Nginx TLS Let's Encrypt, respaldos MySQL verificables | Aceptado (sujeto a ratificación en G3) |
| [ADR-010](../adr/ADR-010-toolchain-baseline.md) | Línea base de toolchain: PHP 8.4, Laravel 13, Pest 5, Larastan 3, Flutter 3.50, Melos 8 | Aceptado |
| [ADR-011](../adr/ADR-011-livewire-dashboard.md) | Dashboard administrativo con Livewire 4 + Alpine sobre sesión web y casos de uso existentes | Aceptado (sujeto a ratificación en G3) |

---

## 9. Constitución, puertas y control de cambios

### Principios no negociables (C-01…C-18)

C-01 la spec manda · C-02 trazabilidad total · C-03 aislamiento multi-tenant inviolable · C-04 integridad
transaccional e idempotencia · C-05 cero overbooking · C-06 dinero exacto e inmutable · C-07 Clean Architecture ·
C-08 estándares de código · C-09 tiempo real < 200 ms · C-10 mobile-first y ergonomía · C-11 Zero-Login seguro ·
C-12 seguridad y privacidad por diseño (Ley 1581) · C-13 rendimiento y recursos · C-14 observabilidad y
auditoría · C-15 calidad verificable · C-16 puertas de aprobación · C-17 simplicidad sostenible (ADR por
dependencia) · C-18 tiempo y zona horaria (UTC + zona del tenant).

### Puertas

| Puerta | Estado |
|---|---|
| G1 — Especificación | Aprobada 2026-11-17 (OQ-01…OQ-07 resueltas) |
| G2 — Plan | Aprobada 2026-11-17 |
| G3 — Implementación (F1, F2, F3) | **Pendiente** para F1 (D-01), F2 y F3 |
| G4 — Convergencia | Pendiente |

### Control de cambios (spec §14)

| ID | Fecha | Cambio |
|---|---|---|
| CC-01 | 2026-11-17 | Aprobación de la spec, OQ resueltas, matriz de planes como línea base |
| CC-02 | 2026-11-17 | ADR-005: embudo público a Blade/Alpine; RNF-06 a ≤ 250 KB / TTI ≤ 3 s; re-planificación de T-160…T-165 y alta de T-100 |
| CC-03 | 2026-11-23 | El cliente no usa Flutter: se elimina `apps/client_pwa`; solo app Flutter del barbero |
| CC-04 | 2026-12-02 | Contrato de `tenants.settings` y API administrativa de E-03 (§8.8) |
| CC-05 | 2026-12-04 | Contrato de reserva Zero-Login de E-04 (§8.9) |
| CC-06 | 2026-12-15 | Dashboard administrativo de E-05 (§8.10) y ADR-011 |
| CC-07 | 2026-12-17 | Página pública de reserva de E-06 (§8.11) |
| CC-08 | 2026-12-19 | Operación/despliegue de E-07 (§8.12), orden *lock* → lectura en §8.5 y allowlist Redis |
| CC-09 | 2026-12-27 | Contrato de tiempo real de E-08 (§8.13) |

### Preguntas abiertas (OQ) — todas resueltas el 2026-11-17

OQ-01 matriz de planes aceptada como línea base (validar límites/precios con negocio en D-09) · OQ-02 una sede por
tenant · OQ-03 SMS Twilio en F1 + WhatsApp Cloud API en F3 · OQ-04 pasarela de pagos en ADR-008 antes de F3
(D-08) · OQ-05 sin propinas/descuentos/adicionales en v1.0 · OQ-06 resuelta con ADR-005 · OQ-07 caja solo registra
efectivo esperado vs. contado.

---

## 10. Riesgos principales (plan §12)

| Riesgo | Mitigación |
|---|---|
| Fuga de datos entre tenants | `TenantScope`, suite de fuga en CI, revisión de `withoutGlobalScopes`, pruebas de canales |
| Overbooking por condición de carrera | *Hold* Lua + mutex MySQL + prueba de concurrencia 50-way (validada en MySQL real) |
| Latencia WS > 200 ms bajo carga | Sonda `emitted_at`, escalado Reverb con Redis, pruebas de carga (p95 42 ms con 1.000 conexiones en local) |
| Peso del cliente web en 3G | Resuelto con ADR-005; presupuesto verificado con Lighthouse CI |
| Redis como punto único de falla | Degradación segura (RNF-15), respaldo con locking MySQL y sondeo; persistencia/réplica |
| OTP/WhatsApp: costos, bloqueos y aprobación de plantillas | Interfaz `OtpChannel`, *fallback* SMS, iniciar verificación de Meta en F2 (D-04, D-11) |
| Errores de dinero | `Money` con `bcmath`, pruebas de propiedades, `Idempotency-Key`, transacciones inmutables |
| Mala conectividad en sala | Estados explícitos, reintentos idempotentes, resincronización con *snapshot* |
| Cumplimiento Ley 1581 | Consentimiento, minimización, anonimización, política de privacidad (D-10) |
| Crecimiento de alcance | Backlog separado y control de cambios |
| Un solo desarrollador | Documentación SEDD, ADR, pruebas y trazabilidad al día |

---

## 11. Runbooks (operación)

| Runbook | Contenido |
|---|---|
| [deployment-staging.md](../runbooks/deployment-staging.md) | Arquitectura del entorno, requisitos previos (DNS, firewall, Docker, usuario `fadespace`, secretos), primer despliegue, TLS con Let's Encrypt, actualización y *rollback*, verificación, diagnóstico |
| [backup-restore.md](../runbooks/backup-restore.md) | Respaldo diario `mysqldump --single-transaction` + gzip + `.sha256`, retención 30 días, copia externa `rclone`, instalación del *timer* systemd, restauración verificada y simulacro; PITR con *binlog* documentado |
| [realtime-monitoring.md](../runbooks/realtime-monitoring.md) | Arquitectura Reverb, canales y eventos, sonda de latencia (`realtime:probe`, `latency_probe.dart`), monitor en app, carga WebSocket (`ws-latency.mjs`/`ws-latency.js`), degradación y diagnóstico |

---

## 12. Decisiones abiertas (D-01…D-11) y pendientes (P-01…P-15)

> Fuente única: [`05-decisiones-y-pendientes.md`](../05-decisiones-y-pendientes.md). **Ninguna decisión D puede
> cerrarla un agente sin autorización humana.**

### Decisiones humanas abiertas

| ID | Decisión | Desbloquea | Estado |
|---|---|---|---|
| **D-01** | Firmar **G3 de F1** (T-172) y ratificar **ADR-009 y ADR-011** | Cierre formal de F1; T-172 `[x]`; ADR dejan de estar sujetos a ratificación | Abierta |
| **D-02** | Proveedor/VPS de *staging*, región, tamaño, dominio/DNS, correo Let's Encrypt, acceso SSH | T-170 real y mediciones T-008/T-171/T-206/T-207 en *staging* | Abierta |
| **D-03** | Copia externa (`rclone`: S3/Backblaze/Drive/otro), monitoreo y alertas, *binlog*/PITR, calendario de restauración | RNF-05/12/17; cierre operativo de T-170 | Abierta |
| **D-04** | Cuenta Twilio, costos SMS, *sender* colombiano, presupuesto | Envío real de OTP; T-137/T-138 sin `LogOtpChannel` | Abierta |
| **D-05** | WebPageTest real (T-164) o dispensa formal con Lighthouse CI | Cierre de T-164 y RNF-06 | Abierta |
| **D-06** | Publicación en GitHub y protección de rama | Validación remota del CI y protección completa de `main` | **Cerrada (2026-12-27):** PR #4 fusionado con *squash* en `main` (`46d6953`) con 4 jobs verdes y protección con 4 checks |
| **D-07** | `applicationId` Android, *bundle id* iOS, firma, cuentas Google Play/Apple Developer y *testers* | T-229 y distribución interna F2 | Abierta |
| **D-08** | Pasarela de pagos (Wompi, Stripe u otra) y escribir ADR-008 | RF-36 y suscripciones F3 (antes de T-331) | Abierta |
| **D-09** | Validar matriz de planes y precios con negocio (tramos `pro_barbershop`, límites de `enterprise`) | T-330, `PlanGate`, *feature gating* (F3) | Abierta |
| **D-10** | Privacidad Ley 1581: consentimiento, política, retención/purga de `audit_logs`, anonimización, revisión legal | RNF-11, T-312, T-341, operación con datos reales | Abierta |
| **D-11** | WhatsApp Cloud API / Meta: verificación de negocio, número, plantillas | T-310, T-311 y RF-35 (F3) | Abierta |

### Pendientes técnicos y de documentación

| ID | Pendiente | Estado / dónde se cierra |
|---|---|---|
| **P-01** | *Push* de E-06, E-07, E-08 y documentación | **Cumplido:** PR #4 fusionado en `main` con *squash* (`46d6953`, 2026-12-27; run `52164699638` en verde); cerrado por D-06 |
| **P-02** | Primer *run* remoto del CI con `booking-web`, `infra` y E-08 | **Cumplido** (4 jobs verdes en PR #4, 2026-12-27) |
| **P-03** | Protección de `main` con el 4.º check | **Cumplido** (reaplicada con 4 checks el 2026-12-27) |
| **P-04** | Despliegue real en *staging*: `docker build`/`compose up`, `ext-ev`, Supervisor, TLS, *timers*, respaldo programado, PITR, monitoreo | T-170 con D-02/D-03/D-04 |
| **P-05** | Verificación WebPageTest con dispositivo real (T-164) | D-05 |
| **P-06** | Validación en dispositivo real y en *staging* de T-008/T-206/T-207/T-171 | D-02 + T-008/T-170 |
| **P-07** | Ejecutar `k6 run backend/tests/Load/ws-latency.js` | Solo `node --check`; la corrida real usó `ws-latency.mjs`; entorno con k6 o *staging* (T-207/T-344) |
| **P-08** | E2E con Redis realmente caído en *staging* | T-344 (hoy fallo simulado en `RedisDownTest` + sondeo) |
| **P-09** | Consumo de *snapshots*, reconexión y *fallback* dentro de la app del barbero | Paquete y endpoints listos; T-222/T-228 (E-10) |
| **P-10** | Gestión/auditoría de *display devices* y UI de Pantalla de TV | Base en E-08 (T-204); T-243/T-244/T-245 (E-11) |
| **P-11** | Cobertura formal ≥ 80 % PHP (`Domain`/`Application`) y ≥ 70 % Flutter (`domain`/`data`), `EXPLAIN` formal | T-171/T-345 |
| **P-12** | Contrato OpenAPI final de `/api/v1` y *runbooks* de cierre | No existe `docs/openapi/` aún; T-345 |
| **P-13** | Checklist manual de accesibilidad/WCAG 2.1 AA y 360 px en dispositivo real | T-343 |
| **P-14** | Retención/purga de `audit_logs` y anonimización de clientes | T-341 / D-10 |
| **P-15** | Envío real de OTP con Twilio y medición de entrega/fallo | D-04 + T-137/T-138 |

### Criterio «listo para el siguiente sprint»

| Requisito | Tipo | Estado |
|---|---|---|
| `composer quality` verde y auditoría limpia | Obligatorio | Cumplido (Pint, PHPStan 8, audit, Pest 243/1.487) |
| `flutter analyze` + pruebas del workspace | Obligatorio | Cumplido (`dart format` sin cambios, analyze limpio, 35 pruebas en 5 paquetes/apps) |
| Documentación de contrato y estado al día | Obligatorio | Cumplido en la pasada del 2026-12-27 |
| Cambios de E-06…E-08 publicados y CI remoto verde | Obligatorio | Cumplido — PR #4 fusionado en `main` (`46d6953`) con 4 jobs verdes (D-06 y P-01 cerrados) |
| Protección de `main` con 4 checks | Recomendado | Cumplido (P-03) |
| G3 de F1 firmada y ADR-009/011 ratificados | Obligatorio para declarar F1 cerrada | Pendiente (D-01) |
| *Staging* público con TLS, respaldo y monitoreo | Obligatorio para cerrar F1 | Pendiente (D-02/D-03/D-04) |
| Twilio real y OTP verificado | Obligatorio antes de producción | Pendiente (D-04) |
| Cuentas de distribución móvil y privacidad legal | Obligatorio antes de T-229/producción | Pendiente (D-07/D-10) |

**Orden sugerido:** (1) D-01: firma G3 y ratificación de ADR; (2) en paralelo, iniciar E-09/E-10 en local;
(3) D-02/D-03/D-04 para montar *staging* y cerrar T-170/T-164/T-008; (4) D-07/D-10/D-11 antes del cierre de F2;
(5) D-08/D-09 antes de F3.

---

## 13. Foto actual del repositorio (2026-12-27)

- **PR #4:** https://github.com/BloxyBlocks/FadeSpace/pull/4 — fusionado con *squash* en `main` el 2026-12-27
  (`46d6953`) tras CI remoto en verde con los 4 jobs (run `52164699638`); incluye E-06, E-07, E-08 y el resumen
  integral. D-06 y P-01 cerrados.
- **`main`:** `46d6953`; protegida con los 4 checks obligatorios. El cierre documental de D-06/P-01 se registró en
  un PR de seguimiento el mismo 2026-12-27.
- **Issues/pendientes formales:** D-01…D-11 y P-01…P-15 en `05-decisiones-y-pendientes.md` (D-06 cerrada; P-01,
  P-02 y P-03 cumplidos).
- **Próximo paso natural:** firma de G3 (D-01) y arranque de E-09/E-10, que no dependen de *staging*; el *release*
  F2 (E-12) sí depende de las decisiones de *staging* y distribución móvil.

### Mapa de documentos fuente

| Documento | Contenido |
|---|---|
| [`docs/00-constitucion.md`](../00-constitucion.md) | Principios C-01…C-18, capas, multi-tenant, estándares, seguridad, DoD, puertas G1–G4, glosario |
| [`docs/01-spec.md`](../01-spec.md) | Visión, alcance, actores, US, RF, RN, RNF, modelo de datos, §8.8–§8.13 por épica, planes, ESC, OQ, backlog, CC |
| [`docs/02-plan.md`](../02-plan.md) | Arquitectura, estructura backend/móvil, datos, Redis, API, seguridad, pruebas, ADR, fases, riesgos |
| [`docs/03-tasks.md`](../03-tasks.md) | Tareas por épica/fase con estado y notas de cierre |
| [`docs/04-traceability.md`](../04-traceability.md) | Matriz constitución/RF/RNF/RN/US/ESC → módulo → tarea → prueba → estado, y detalle por épica |
| [`docs/05-decisiones-y-pendientes.md`](../05-decisiones-y-pendientes.md) | Registro único de D-01…D-11, P-01…P-15 y criterio de siguiente sprint |
| [`docs/adr/README.md`](../adr/README.md) | Índice y estado de ADR-001…ADR-011 y evidencia de *spikes* |
| [`docs/ci.md`](../ci.md) | Pipeline de 4 jobs, equivalentes locales, protección de ramas y mantenimiento |
| [`docs/runbooks/`](../runbooks/) | Despliegue a staging, respaldo/restauración y monitoreo de tiempo real |
| [`docs/status/`](../status/) | Informes de cierre E-01…E-08 con evidencia, límites y pendientes; `evidence/` con JSON/txt |
| [`README.md`](../../README.md) | Estado, estructura del monorepo, requisitos y comandos de backend, móvil y Docker |
