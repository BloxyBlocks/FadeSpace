# Informe de cierre — E-04 «Disponibilidad y reserva Zero-Login»

**Épica:** E-04 · **Fase:** F1 — MVP Core
**Fecha de cierre:** 2026-12-04
**Autor:** Diego Alejandro Zamora Gallego
**Alcance:** T-130 … T-146 de `docs/03-tasks.md`
**Estado:** E-04 cerrada con pruebas automatizadas y validación local (SQLite); ver §5 y §7

---

## 1. Resumen ejecutivo

| Estado | Tareas |
|---|---|
| Completadas y verificadas | **17** — T-130…T-146 |
| Con evidencia parcial | 0 |

E-04 entrega el embudo completo de reserva sin login sobre la base de E-02/E-03:

- disponibilidad calculada en dominio con horarios, citas, bloqueos, *holds*, duración acumulada, *buffer* y
  antelaciones;
- *holds* atómicos por franja con TTL de 180 s y liberación explícita, con respaldo en caché para entornos sin Redis;
- OTP de 6 dígitos almacenado como *hash*, límites por teléfono/IP y token Sanctum de cliente con *ability*
  `customer:booking` y 30 días de vigencia;
- confirmación transaccional con bloqueo pesimista por barbero, revalidación de disponibilidad, *snapshot* de
  servicios, `Idempotency-Key`, auditoría y eventos posteriores al *commit*;
- cancelación y reprogramación por el cliente con ventana configurable, cancelación por personal, `no_show` con
  gracia y expiración automática de citas `pending`;
- máquina de estados de la cita, auditoría de todas las transiciones y prueba de concurrencia 50-way.

**Verificación ejecutada:** `composer quality` en verde con Pint limpio, PHPStan nivel 8 sin errores,
`composer audit` sin avisos y Pest **167 pruebas / 882 aserciones**. La prueba 50-way se ejecutó de forma secuencial
sobre SQLite; Redis real y MySQL/Docker no estaban disponibles (§7).

**Base de partida:** 95 pruebas / 432 aserciones al cierre de E-03. E-04 añade **72 pruebas y 450 aserciones**.

---

## 2. Detalle por tarea

### T-130 — Persistencia de clientes y citas ✅

- Migración `2026_12_04_000001_create_customers_table.php`: `tenant_id`, nombre, teléfono E.164 único por tenant,
  consentimiento, `whatsapp_opt_in`, `anonymized_at` e índices por tenant/teléfono.
- Migración `2026_12_04_000002_create_appointments_table.php`: barbero, cliente, estado, `scheduled_date` local,
  `scheduled_start`/`scheduled_end` UTC, `buffer_minutes`, `total_price`, `source`, `booking_reference`,
  `idempotency_key`, cancelación y `is_walk_in`. Índices
  `(tenant_id, barber_id, scheduled_date, status)`, `(tenant_id, customer_id, scheduled_start)` y
  `(tenant_id, status, scheduled_start)`; referencia e idempotencia únicas por tenant.
- Migración `2026_12_04_000003_create_appointment_services_table.php`: *snapshot* de nombre, precio, duración,
  *buffer* y posición.
- Modelos `Customer`, `Appointment` y `AppointmentService` con `BelongsToTenant`; *factories* `CustomerFactory` y
  `AppointmentFactory`.

### T-131 — Value objects de dominio ✅

- `Domain/Shared/Money`: aritmética exacta con `bcmath`, dos decimales, porcentaje *half-up* y comparaciones.
- `Domain/Shared/TimeRange`: rangos UTC, duración, traslapes y conversión desde cadenas.
- `Domain/Shared/RateCounter`: contrato para los límites de OTP.
- Se reutilizan `Domain/Shared/PhoneNumber` (E.164) y el puerto `Clock` de E-02.
- Pruebas: `tests/Unit/Domain/Shared/{MoneyTest,PhoneNumberTest,DomainExceptionTest}.php`.

### T-132 — Disponibilidad pura ✅

- `SlotGrid` genera la cuadrícula según `slot_grid_minutes` y el horario del barbero.
- `AvailabilityCalculator` combina horario del tenant, horario del barbero, citas activas, bloqueos, *holds*, duración
  total y antelaciones mínima/máxima.
- `ServiceDuration` acumula duraciones y aplica el mayor *buffer* una sola vez (RN-08).
- Pruebas: `tests/Unit/Domain/Scheduling/{SlotGridTest,AvailabilityCalculatorTest}.php`.

### T-133 — Consulta pública de disponibilidad ✅

- `GetAvailability` resuelve servicios y barberos en lote mediante `ServiceStore::findMany`,
  `ScheduleStore::listForBarbers` y `TimeBlockStore::listForBarbersBetween`, evitando N+1.
- `GET /api/v1/public/availability` devuelve franjas UTC con los barberos disponibles, zona horaria, minutos ocupados
  y *buffer*.
- Pruebas: `tests/Feature/Booking/AvailabilityTest.php` (11 casos, incluidos aislamiento y validación).

### T-134 — Primer disponible ✅

- `FirstAvailableSelector::select` elige la franja más temprana y desempata por menor carga diaria y luego por
  `barber_id`; `selectAt` exige un inicio exacto.
- Pruebas: `tests/Unit/Domain/Scheduling/FirstAvailableSelectorTest.php`.

### T-135 — Hold atómico ✅

- `RedisSlotHoldStore` ejecuta un único *script* Lua que comprueba y escribe la franja, el índice por barbero/día y el
  *hold* de sesión, con TTL de 180 s.
- `CacheSlotHoldStore` implementa el mismo puerto cuando Redis no está configurado; limpia claves e índice cuando el
  *hold* lógico venció pero el TTL real del caché persiste.
- Contrato `SlotHoldStore` con crear, buscar, buscar por sesión, listar, liberar y detectar conflictos.

### T-136 — Casos de uso y endpoints de hold ✅

- `CreateSlotHold` revalida la disponibilidad, reemplaza el *hold* previo de la misma sesión y devuelve el vencimiento.
- `POST /api/v1/public/holds` (201) y `DELETE /api/v1/public/holds/{hold}?session_id=…` (204).
- La disponibilidad excluye *holds* vivos; crear un *hold* sobre una franja tomada devuelve `SLOT_HELD` (409).
- Pruebas: `tests/Feature/Booking/SlotHoldTest.php` (8 casos, creación, conflicto, reemplazo, liberación y vencimiento).

### T-137 — OTP seguro y limitado ✅

- `RedisOtpStore` guarda únicamente el hash, los intentos y la expiración; `OtpHasher` aplica SHA-256 sobre
  teléfono + código y el código en claro nunca se persiste.
- `OtpChannel` con `LogOtpChannel` para local y `SmsOtpChannel` (Twilio, ADR-006) para producción.
- `TenantRateCounter` aplica 3 solicitudes/hora por teléfono y 10/hora por IP; 5 intentos por código.
- Pruebas: `tests/Feature/Booking/OtpTest.php`.

### T-138 — Endpoints OTP y token de cliente ✅

- `POST /api/v1/public/otp/request` responde `202` con `expires_at` y el cliente; `debug_code` solo con
  `BOOKING_OTP_DEBUG=true`.
- `POST /api/v1/public/otp/verify` responde `201` con token Sanctum `customer:booking`, tipo `Bearer` y 30 días de
  vigencia.
- Códigos estables: `OTP_INVALID`, `OTP_EXPIRED`, `OTP_LOCKED`, `OTP_RATE_LIMITED`, `CONSENT_REQUIRED`.

### T-139 — Resolución de clientes ✅

- `CustomerResolver` hace *upsert* por teléfono dentro del tenant, normaliza a E.164, exige consentimiento y registra
  `whatsapp_opt_in`; `EloquentCustomerStore` persiste y devuelve `CustomerRecord`.
- Cubierto por `OtpTest` y `ZeroLoginBookingTest`.

### T-140 — Confirmación transaccional ✅

- `ConfirmAppointment` bloquea al barbero con `lockBarber`, revalida la franja dentro de la transacción con
  `ResolveBookableSlot`, rechaza `SLOT_TAKEN` y crea la cita y sus servicios con *snapshot*.
- `Idempotency-Key` obligatoria (≤ 64 caracteres): la primera confirmación crea y las repeticiones devuelven la misma
  cita; también se comprueba dentro de la transacción para cubrir carreras.
- Audita `appointment.confirmed`, libera el *hold* y publica `AppointmentConfirmed` después del *commit*.
- Pruebas: `tests/Feature/Booking/ZeroLoginBookingTest.php` (9 casos).

### T-141 — Concurrencia 50-way ✅ (SQLite secuencial)

- `tests/Integration/Booking/ConcurrentBookingTest.php`: 50 confirmaciones sobre la misma franja producen exactamente
  1 éxito y 49 `409`; 50 *holds* producen 1 éxito y 49 `409`.
- La prueba es secuencial porque la suite usa SQLite en memoria. La validación con procesos reales y
  `SELECT … FOR UPDATE` sobre MySQL/Docker queda como pendiente explícito (§7).

### T-142 — Máquina de estados ✅

- Enums `AppointmentStatus`, `AppointmentSource` y `CancelledBy`.
- `AppointmentStateMachine`: `pending → confirmed|cancelled`, `confirmed → in_chair|cancelled|no_show`,
  `in_chair → completed`; el resto lanza `INVALID_STATUS_TRANSITION` (409).
- Pruebas: `tests/Unit/Domain/Scheduling/AppointmentStateMachineTest.php`.

### T-143 — Cancelación y reprogramación del cliente ✅

- `CancelAppointment` valida pertenencia, estado y ventana `cancel_window_minutes`; audita `appointment.cancelled`.
- `RescheduleAppointment` valida ventana, revalida la nueva franja y audita `appointment.rescheduled`.
- Endpoints `GET /public/customer/appointments`, `GET .../{appointment}`, `POST .../cancel` y `POST .../reschedule`.
- Pruebas: `tests/Feature/Booking/CustomerCancelTest.php` (9 casos).

### T-144 — Personal, no-show y sugerencias ✅

- `CancelAppointment` registra `cancelled_by=admin|barber`; `MarkNoShow` exige superar `grace_minutes` y devuelve
  `NO_SHOW_TOO_EARLY` si se intenta antes.
- `GET /api/v1/admin/appointments/no-show-suggestions` lista citas confirmadas que superaron la gracia.
- El comando `appointments:suggest-no-show` (cada 10 minutos) recorre los tenants y emite
  `AppointmentNoShowSuggested` por sugerencia.
- Pruebas: `tests/Feature/Booking/StaffCancelNoShowTest.php` (8 casos).

### T-145 — Expiración de pendientes ✅

- `ExpirePendingAppointments` cancela citas `pending` creadas hace más de 60 minutos con
  `cancelled_by=system` y `cancel_reason=pending_expired`; audita `appointment.expired` y publica el evento.
- `appointments:expire-pending` se programa cada minuto con `withoutOverlapping()` y recorre todos los tenants activos.
- Pruebas: `tests/Feature/Booking/ExpirePendingTest.php` (3 casos).

### T-146 — Auditoría ✅

- `AuditRecorder`/`DatabaseAuditRecorder` se usan en login/logout, revocación de dispositivos, alta/edición/baja de
  barberos y comisiones, servicios y precios, configuración, horarios, bloqueos y citas.
- Acciones de cita cubiertas: `appointment.confirmed`, `appointment.cancelled`, `appointment.rescheduled`,
  `appointment.no_show` y `appointment.expired`.
- Las aserciones sobre `audit_logs` viven en las suites de E-02, E-03 y E-04.

---

## 3. Arquitectura y decisiones aplicadas

- **Clean Architecture:** dominio puro en `App\Domain\Scheduling` y `App\Domain\Shared`; casos de uso y puertos en
  `App\Application\Booking`; Eloquent, caché, Redis, OTP y HTTP en infraestructura/HTTP.
  `tests/Architecture/LayersTest.php` permanece en verde.
- **Multi-tenant *fail-closed*:** `TenantContext` resuelve el tenant por `Host`; los repositorios usan
  `BelongsToTenant`/`TenantScope`. Ningún *payload* acepta `tenant_id` del cliente.
- **Hold vs. cita:** el *hold* es una mejora de experiencia; la autoridad final es la revalidación transaccional con
  bloqueo por barbero. Así, confirmar sin *hold* sigue siendo seguro si la franja está libre.
- **Idempotencia:** middleware `idempotency` + comprobación dentro de la transacción; la clave es única por tenant en
  `appointments`.
- **Eventos:** `BookingEventPublisher` abstrae el despacho; la implementación Laravel publica dentro de
  `TransactionManager::afterCommit`.
- **OTP:** se almacena el hash, nunca el código; `debug_code` queda desactivado por defecto.
- **Reloj:** `Clock` permite congelar el tiempo en pruebas (`Tests\Support\MutableClock` sincroniza Carbon, Eloquent y
  Sanctum).
- **Fallback de Redis:** el proveedor enlaza `RedisSlotHoldStore` solo si `cache.default=redis`; en pruebas y entornos
  sin Redis se usa `CacheSlotHoldStore`.

---

## 4. Endpoints añadidos

Públicos (tenant por `Host`):

| Método | Ruta | Propósito |
|---|---|---|
| `GET` | `/api/v1/public/availability` | Franjas disponibles por servicios, fecha y barbero opcional |
| `POST` | `/api/v1/public/holds` | Crear *hold* de 180 s |
| `DELETE` | `/api/v1/public/holds/{hold}` | Liberar *hold* de la sesión |
| `POST` | `/api/v1/public/otp/request` | Solicitar OTP |
| `POST` | `/api/v1/public/otp/verify` | Verificar OTP y emitir token de cliente |
| `POST` | `/api/v1/public/appointments` | Confirmar cita (token + `Idempotency-Key`) |
| `GET` | `/api/v1/public/customer/appointments` | Citas del cliente autenticado |
| `GET` | `/api/v1/public/customer/appointments/{appointment}` | Detalle de una cita propia |
| `POST` | `/api/v1/public/customer/appointments/{appointment}/cancel` | Cancelar dentro de la ventana |
| `POST` | `/api/v1/public/customer/appointments/{appointment}/reschedule` | Reprogramar dentro de la ventana |

Administrativos (Sanctum de personal):

| Método | Ruta | Propósito |
|---|---|---|
| `GET` | `/api/v1/admin/appointments?date=Y-m-d[&barber_id=]` | Agenda diaria (barbero: solo la propia) |
| `POST` | `/api/v1/admin/appointments` | Alta manual con `Idempotency-Key` |
| `POST` | `/api/v1/admin/appointments/{appointment}/cancel` | Cancelación por personal |
| `POST` | `/api/v1/admin/appointments/{appointment}/no-show` | Marcar inasistencia tras la gracia |
| `GET` | `/api/v1/admin/appointments/no-show-suggestions` | Sugerencias de inasistencia |

---

## 5. Verificación ejecutada

```text
composer quality
  pint --test                       → passed
  phpstan analyse (nivel 8)         → passed, errors: 0
  composer audit --locked           → sin avisos de seguridad
  php artisan test --compact        → 167 pruebas / 882 aserciones, todas en verde
```

Suites nuevas o ampliadas:

```text
tests/Feature/Booking/AvailabilityTest.php             11
tests/Feature/Booking/SlotHoldTest.php                  8
tests/Feature/Booking/OtpTest.php                       8
tests/Feature/Booking/ZeroLoginBookingTest.php          9
tests/Feature/Booking/CustomerCancelTest.php            9
tests/Feature/Booking/StaffCancelNoShowTest.php         8
tests/Feature/Booking/ExpirePendingTest.php             3
tests/Integration/Booking/ConcurrentBookingTest.php     2
tests/Unit/Domain/Scheduling/AppointmentStateMachineTest.php
tests/Unit/Domain/Scheduling/SlotGridTest.php
tests/Unit/Domain/Scheduling/AvailabilityCalculatorTest.php
tests/Unit/Domain/Scheduling/FirstAvailableSelectorTest.php
tests/Unit/Domain/Shared/MoneyTest.php
```

La suite completa también mantiene en verde arquitectura, aislamiento multi-tenant, autenticación de personal,
catálogo, horarios, bloqueos y *seed*.

### Migraciones

Las migraciones nuevas se ejecutaron en la suite con SQLite en memoria. No se hizo `migrate:fresh --seed` manual porque
el *seed* de E-03 no crea citas ni clientes; las *factories* cubren ambos modelos.

---

## 6. Hallazgos y ajustes relevantes

1. **Desempate del primer disponible.** Pint convirtió una comparación `==` de `DateTimeImmutable` en `===`; al
   comparar instancias distintas con el mismo instante, el desempate por carga no se aplicaba. Se corrigió comparando
   *timestamps* (`getTimestamp()`), con regresión cubierta por `FirstAvailableSelectorTest`.
2. **Fechas en SQLite.** `scheduled_date` se guardaba como `Y-m-d H:i:s` en SQLite; las consultas por día se
   normalizaron con `whereDate(...)` en `listActiveForBarbersOnDate` y `listForDate`.
3. **Cliente autenticable.** `Customer` implementa `Authenticatable` para que `EnsureCustomerToken`, el *throttle* y
   Sanctum resuelvan `getAuthIdentifier()` sin adaptadores especiales.
4. **Liberación de hold.** `CreateSlotHold::release` devolvía `void`; el controlador interpretaba siempre
   `HOLD_NOT_FOUND`. Ahora devuelve `bool` y distingue liberación exitosa, *hold* inexistente y sesión ajena.
5. **Caché de holds vencidos.** `CacheSlotHoldStore` limpia la clave de franja y el índice cuando el *hold* lógico
   venció pero el TTL físico del caché aún persiste, evitando bloqueos fantasma.
6. **Avisos de seguridad de Laravel.** `composer audit` detectó 14 avisos en `laravel/framework` 13.42.0
   (incluidos *mass assignment* y *IP spoofing*). Se actualizó a 13.45.0 con sus dependencias; la auditoría quedó sin
   avisos y la suite siguió en verde.
7. **PHPStan nivel 8.** Se tiparon `Money`, las listas de parámetros del cliente Redis, los accesos anulables de OTP y
   *holds*, y los comandos de prueba. No se añadieron *baselines* ni supresiones.

---

## 7. Límites y pendientes explícitos

| Elemento | Estado | Dónde se cierra |
|---|---|---|
| Prueba 50-way con procesos reales | Secuencial sobre SQLite; 1 éxito / 49 `409` | Repetir con MySQL y procesos concurrentes en Docker |
| Redis real para *holds* y OTP | Adaptadores implementados; pruebas con caché *array* | Validar con Redis en `compose.yaml` |
| UI de reserva (disponibilidad, *hold*, OTP, confirmación) | API lista | T-161/T-162 |
| “Mi cita” (ver, cancelar, reprogramar) | API lista | T-163 |
| Acción visual de `no_show` en agenda | API y comando listos | T-249 |
| Exclusividad estricta de un `in_chair` por barbero | Transición modelada | T-223 |
| Proveedor SMS real | `SmsOtpChannel` implementado | Configurar Twilio y validar entrega |
| Vista de auditoría filtrable | Datos y acciones registrados | T-154 |
| `EXPLAIN` formal de los índices de agenda | Índices creados y consultas cubiertas por pruebas | T-133/T-141 |

---

## 8. Inventario de archivos principales

```text
backend/
  app/Domain/Shared/{Money,TimeRange,RateCounter,Clock,PhoneNumber}.php
  app/Domain/Scheduling/{SlotGrid,AvailabilityCalculator,ServiceDuration,FirstAvailableSelector,BarberAvailability,SelectedSlot,Slot,AppointmentStatus,AppointmentSource,CancelledBy,AppointmentStateMachine}.php
  app/Application/Booking/{GetAvailability,CreateSlotHold,RequestOtp,VerifyOtp,CustomerResolver,ConfirmAppointment,ResolveBookableSlot,CancelAppointment,RescheduleAppointment,MarkNoShow,SuggestNoShowAppointments,ExpirePendingAppointments}.php
  app/Application/Booking/{*Input,*Record,*Draft,*Result,Events/*,Ports/*}.php
  app/Infrastructure/Booking/{EloquentCustomerStore,EloquentAppointmentStore,RedisOtpStore,CacheSlotHoldStore,RedisSlotHoldStore,LogOtpChannel,SmsOtpChannel,SanctumCustomerAccessTokenIssuer,LaravelBookingEventPublisher,BookingServiceProvider}.php
  app/Infrastructure/Booking/Redis/{RedisClient,LaravelRedisClient}.php
  app/Http/Controllers/Api/V1/Public/{AvailabilityController,HoldController,OtpController,AppointmentController,CustomerAppointmentController}.php
  app/Http/Controllers/Api/V1/Admin/AppointmentController.php
  app/Http/Middleware/{EnsureCustomerToken,RequireIdempotencyKey}.php
  app/Http/Requests/Api/V1/{Public,Admin}/*.php
  app/Http/Resources/{AvailabilityResource,SlotHoldResource,AppointmentResource,CustomerResource}.php
  app/Console/Commands/{ExpirePendingAppointmentsCommand,SuggestNoShowAppointmentsCommand}.php
  database/migrations/2026_12_04_00000{1,2,3}_*.php
  database/factories/{CustomerFactory,AppointmentFactory}.php
  config/booking.php · routes/api.php · routes/console.php
  tests/Feature/Booking/*.php
  tests/Integration/Booking/ConcurrentBookingTest.php
  tests/Unit/Domain/{Scheduling,Shared}/*.php
  tests/Support/MutableClock.php · tests/Pest.php
  composer.json · composer.lock   (Laravel 13.45.0 y dependencias parcheadas)
docs/
  01-spec.md · 03-tasks.md · 04-traceability.md · status/E-04-report.md
```

---

## 9. Control de cambios del informe

| Versión | Fecha | Cambio |
|---|---|---|
| 1.0 | 2026-12-04 | Informe inicial de cierre de E-04: T-130…T-146 completadas, endpoints, verificación local (167 pruebas / 882 aserciones), actualización de seguridad de Laravel y límites explícitos. |
