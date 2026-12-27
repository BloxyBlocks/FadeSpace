# Tareas — FadeSpace

**Versión:** 1.8  
**Estado:** F0 cerrada en G2 (2026-11-17) · infraestructura validada en entorno real (T-100) · **E-02 cerrada (2026-11-23)** · **E-03 cerrada (2026-12-02)** · **E-04 cerrada (2026-12-04)** · **E-05 cerrada (2026-12-15)** · **E-06 cerrada con T-164 parcial (2026-12-17)** · **E-07 con T-171 completada y T-170/T-172 parciales (2026-12-19)** · **E-08 implementada en local (2026-12-25)** · **registro de decisiones/pendientes (2026-12-27)** · F1 en curso  
**Autor:** Diego Alejandro Zamora Gallego  
**Depende de:** `02-plan.md`

Leyenda: `[ ]` pendiente · `[~]` en curso o validado solo parcialmente (el pendiente se indica en la propia tarea) · `[x]` completada.  
Cada tarea indica entre paréntesis los requisitos que cubre. El primer dígito del número de tarea indica la fase (`T-0xx` F0, `T-1xx` F1, `T-2xx` F2, `T-3xx` F3). Las tareas se ejecutan en orden dentro de su épica salvo que se indique `Dep.`.

**Reglas de uso:**

- Una tarea no se marca `[x]` hasta cumplir la Definición de Hecho de `00-constitucion.md` §10.
- Al completar una tarea se actualiza su fila en `04-traceability.md`.
- Una tarea nueva requiere control de cambios (constitución §14).
- Las **decisiones humanas abiertas (D-NN)** y los **pendientes técnicos (P-NN)** que condicionan tareas se
  centralizan en [`05-decisiones-y-pendientes.md`](05-decisiones-y-pendientes.md); las notas de cada tarea
  parcial los referencian.

---

## F0 — Cimientos

### E-01 Fundaciones, documentación y plataforma de desarrollo

- [x] **T-001** Redactar la constitución (`00-constitucion.md`).
- [x] **T-002** Redactar la especificación (`01-spec.md`).
- [x] **T-003** Redactar el plan (`02-plan.md`).
- [x] **T-004** Redactar tareas y matriz de trazabilidad (`03-tasks.md`, `04-traceability.md`).
- [x] **T-005** Crear el monorepo `fadespace/` y el *scaffold* Laravel: PHP ≥ 8.3, `strict_types`, Pint (PSR-12), Larastan nivel 8, Pest, `Model::preventLazyLoading()` fuera de producción. _(C-08, RNF-13, RNF-14)_
      → `backend/` con PHP **8.4** (Pest 5 exige `^8.4`; ver ADR-010), `pint.json` con `declare_strict_types`, `phpstan.neon` nivel 8, Pest 5 con pruebas de arquitectura y `preventLazyLoading` en `EloquentServiceProvider`. `composer quality` en verde.
- [x] **T-006** Pruebas de arquitectura (Pest Arch / Deptrac): `Domain` no importa `Illuminate`, `Application` no importa `Http`, Eloquent solo en `Infrastructure`. Dep. T-005. _(C-07)_
      → `backend/tests/Architecture/LayersTest.php` en verde.
- [x] **T-007** **Aprobación G1 y G2:** revisión humana de constitución, spec y plan; resolver o aceptar las preguntas abiertas OQ-01…OQ-07. _(C-16)_
      → **Aprobada el 2026-11-17** por el autor: G1 y G2 firmadas; OQ-01…OQ-05 y OQ-07 aceptadas y OQ-06 resuelta con ADR-005 (`01-spec.md` §12, acta en §14).
- [~] **T-008** *Spike* de tiempo real: Reverb + cliente Flutter (móvil y web); medir latencia commit → cliente con `emitted_at`; registrar **ADR-004**. _(RNF-01, C-09)_
      → Medido en local: 40/40 eventos, p50 **17,808 ms**, p95 **18,820 ms** (`spikes/t008/`), ADR-004 escrito y cliente en `fadespace_realtime`. **Pendiente:** validación en dispositivo real y en *staging* público (D-02; P-06 en `05-decisiones-y-pendientes.md`). T-206/T-207 ya midieron en local (p95 19,293 ms y 42 ms).
- [x] **T-009** *Spike* de peso y TTI de Flutter Web en 3G; decidir **ADR-005** (Flutter Web vs. página de reserva liviana). _(RNF-06, OQ-06)_
      → Medido: primera carga real **2,32 MB** (> 2 MB de RNF-06), FCP 4,67 s, sin LCP/TTI medibles; variante wasm 1,90 MB como mejor caso (`spikes/t009/`). **ADR-005 ratificado el 2026-11-14 y aplicado el 2026-11-17**: página Blade/Alpine para el embudo público; el presupuesto definitivo (≤ 250 KB, TTI ≤ 3 s) se verifica en T-164 (F1).
- [x] **T-010** Docker Compose local: PHP-FPM, Nginx, MySQL 8, Redis 7, Mailpit, Reverb. Dep. T-005. _(RNF-18)_
      → `compose.yaml` + `infra/docker/{php,nginx}` (6 servicios, *healthchecks*, redes y volúmenes). **Validada el 2026-11-17 en T-100:** `docker compose config` OK, `up -d --build` con los 6 servicios arriba (MySQL, Redis y Mailpit *healthy*), `migrate:fresh --seed` correcto y `GET /api/v1/health` → **200** con `database` y `cache` en `up`. La validación real corrigió dos defectos: falta de `pcntl` en la imagen PHP (Reverb no arrancaba) y resolución DNS estática en Nginx (502 al recrear `app`).
- [x] **T-011** Pipeline de CI: Pint, Larastan, Pest, `composer audit`, `flutter analyze`, `flutter test`; protección de ramas. Dep. T-005, T-012. _(C-08, C-15, RNF-13)_
      → `.github/workflows/ci.yml` (jobs backend/mobile/infra), política de ramas (`infra/github/branch-protection.json` + `scripts/apply-branch-protection.ps1`) y `docs/ci.md`. **Validada el 2026-11-17 en T-100:** CI remoto **verde** en `main` ([run 44215818457](https://github.com/BloxyBlocks/FadeSpace/actions/runs/44215818457)) y protección aplicada y verificada por API: 3 *status checks* obligatorios, *strict*, `enforce_admins`, sin *force push* ni borrado, historial lineal y conversaciones resueltas. Aprobaciones de PR = **0** mientras exista un solo *maintainer* (GitHub no permite autoaprobar); se elevará a 1 al incorporar un segundo.
- [x] **T-012** *Scaffold* Flutter con `melos`: `apps/barber_app`, `apps/client_pwa`, `packages/{fadespace_core, fadespace_api, fadespace_realtime, fadespace_ui}`; `very_good_analysis`; l10n `es-CO`. _(C-10, RNF-16)_
      → Melos 8.10.1 + *pub workspaces*; 6 paquetes; `flutter analyze` limpio y pruebas en verde (25 pruebas). l10n `es` + `es_CO` con `flutter gen-l10n`. Flutter 3.50 exige `material_ui`/`cupertino_ui` (ADR-010). **CC-03 (2026-11-23):** `apps/client_pwa` se elimina; el workspace queda con la app del barbero y 4 paquetes.
- [x] **T-013** Redactar ADR-001, 002, 003, 006 y 007 (multi-tenant, autenticación, locking, proveedor OTP, estado/navegación Flutter). _(C-17)_
      → `docs/adr/` con ADR-001, 002, 003, 006, 007, más ADR-004, ADR-005 y ADR-010 (dependencias nuevas) y el índice `docs/adr/README.md`.
- [x] **T-014** Observabilidad base: `RequestContext` (`request_id`, `tenant_id`), logs JSON con enmascarado de teléfonos, endpoint de salud. _(C-14, RNF-12)_
      → `Infrastructure/Observability/` (`RequestContext`, `AssignRequestContext`, `ConfigureStructuredLogging`, `MaskSensitiveData`, `RequestContextProcessor`, `HealthChecker`) y `GET /api/v1/health`; cubierto por 6 pruebas.

**Criterio de salida F0:** G1 y G2 aprobadas; *spikes* T-008 y T-009 resueltos con ADR; CI en verde y
protección de rama aplicada (validado en T-100 el 2026-11-17).

> **Estado al 2026-11-17:** **E-01 cerrada y validada en entorno real.** G1/G2 firmadas (T-007) y OQ-01…OQ-07
> resueltas. T-005, T-006, T-009, T-010, T-011 y T-012…T-014 completadas; **T-100 completada**. T-008 queda `[~]`
> por la validación en dispositivo real y bajo carga (T-206/T-207). El CI remoto está verde y `main` está protegida;
> queda abierta la verificación del primer PR real bajo la nueva política.

---

## F1 — MVP Core

- [x] **T-100** *(precondición de F1)* Validar la infraestructura de F0 en un entorno real: `docker compose config`,
  `docker compose up -d --build` y `php artisan migrate --seed`; crear el repositorio remoto, ejecutar el pipeline y
  aplicar la protección de rama con `scripts/apply-branch-protection.ps1`. Cierra T-010 y T-011. _(RNF-18, C-08, C-15)_
      → **Completada el 2026-11-17.** Repositorio público `BloxyBlocks/FadeSpace`; CI verde en `accd5ed`; stack local
      arriba con migraciones y *seed*; `/api/v1/health` → 200; protección de `main` aplicada y verificada por API.
      Los PR **#1** y **#2** se fusionaron con *squash* tras los 3 checks, validando el flujo completo.
      La ejecución real detectó y corrigió tres defectos que CI no cubría: *factory* de `User` no resoluble por el
      *namespace* del modelo, extensión `pcntl` ausente (Reverb) y Nginx con IP obsoleta de `app` tras recrearlo.

### E-02 Multi-tenancy e identidad

- [x] **T-101** Migración, modelo y *factory* de `tenants` (plan, estado, `settings` JSON, dominio único). _(RF-01, RN-02)_
      → `database/migrations/0001_01_01_000000_create_tenants_table.php`, `Infrastructure/Persistence/Eloquent/Models/Tenant.php`, `TenantFactory`, `Domain/Tenancy/{Plan,TenantStatus,TenantSettings,TenantDomain}`. Dominio validado como *host* (incluye subdominios) y único. Pruebas: `tests/Feature/Tenancy/ResolveTenantTest.php`, `tests/Unit/Tenancy/TenantSettingsTest.php`.
- [x] **T-102** *Trait* `BelongsToTenant` + `TenantScope` global + asignación automática de `tenant_id`; ignorar `tenant_id` enviado por el cliente. _(RF-02, RN-01, C-03)_
      → `Infrastructure/Persistence/Eloquent/Concerns/BelongsToTenant.php` y `TenantScope` *fail-closed*: sin contexto lanza `TenantNotResolved`; al crear, `tenant_id` se sobrescribe desde el contexto y nunca es *fillable*. Pruebas: `tests/Integration/Tenancy/TenantIsolationTest.php` (lectura, escritura e intento de `tenant_id` ajeno).
- [x] **T-103** Middleware `ResolveTenant` (dominio → tenant, con caché `tenant:domain:{domain}`) y `EnsureTenantActive`. _(RF-02, RN-45)_
      → `Infrastructure/Tenancy/ResolveTenant.php` resuelve **solo** desde `Host` (cabeceras y *payload* del cliente se ignoran), cachea el dominio y valida formato; `Http/Middleware/EnsureTenantActive.php` responde `TENANT_SUSPENDED` y `TENANT_NOT_FOUND`. Orden de middleware corregido para que el tenant exista antes de `auth:sanctum`. Pruebas: `tests/Feature/Tenancy/ResolveTenantTest.php`.
- [x] **T-104** `TenantContext` por petición y propagación a *jobs* (`TenantAwareJob`). _(RF-02, C-03)_
      → `Infrastructure/Tenancy/TenantContext.php` (*scoped*), `TenantAwareJob` restaura el contexto en el *job* y lo libera al terminar. Prueba: `tests/Integration/Tenancy/TenantIsolationTest.php` («restaura y libera el contexto al ejecutar un job»).
- [x] **T-105** `TenantCache`: prefijo obligatorio `t:{tenantId}:` en claves Redis, caché y *locks*. _(C-03, C-13)_
      → `Infrastructure/Tenancy/TenantCache.php` prefija claves y *locks* con `t:{tenantId}:`. Prueba: aislamiento de claves y valores entre dos tenants en `TenantIsolationTest`.
- [x] **T-106** Comando `tenant:create` (tenant + administrador inicial + configuración por defecto: `America/Bogota`, `COP`, cuadrícula 15 min). _(RF-01, RNF-16)_
      → `Console/Commands/CreateTenantCommand.php` + `Application/Tenancy/ProvisionTenant.php` y `ProvisionTenantInput`; transacción, validación de dominio único y administrador inicial. Pruebas: `tests/Feature/Tenancy/ProvisionTenantTest.php`.
- [x] **T-107** Migración de `users` (rol, `commission_type`, `commission_rate`, `UNIQUE(tenant_id, phone)`) e instalación de Sanctum. _(RF-03, RF-04, RN-03)_
      → `0001_01_01_000000_create_users_table.php` reescrita sobre la línea base pre-release: `tenant_id` (FK), teléfono E.164, rol, comisión, índices y unicidad por tenant. Sanctum **4.5.0**, migración `personal_access_tokens` y `config/sanctum.php` publicados.
- [x] **T-108** Autenticación del personal: `login`, `logout`, `me`, revocación de dispositivos, *throttling* y registro en auditoría. _(RF-03, RNF-10)_
      → `Application/Identity/AuthenticateStaff.php`, `Http/Controllers/Api/V1/Staff/AuthController.php` (`login`, `logout`, `devices`, `devices/{id}`), *throttle* `staff-login` (5/min por tenant + IP + teléfono), token con *ability* `staff` y TTL 90 días, auditoría en `audit_logs`. Pruebas: `tests/Feature/Auth/StaffAuthTest.php`.
- [x] **T-109** *Policies* por rol (`admin`, `barber`) y verificación de pertenencia al tenant en cada caso de uso. _(RF-03, ESC-22)_
      → `Http/Policies/StaffPolicy.php` y `Http/Middleware/EnsureStaffToken.php` (`TENANT_MISMATCH`, `STAFF_INACTIVE`, `INSUFFICIENT_ABILITY`); pertenencia verificada en los casos de uso de identidad. Pruebas: `tests/Feature/Auth/RolePermissionsTest.php` y `StaffAuthTest`.
- [x] **T-110** Suite de **aislamiento multi-tenant** (HTTP, caché, colas, canales) en CI. _(RNF-04, ESC-07, C-03)_
      → `tests/Integration/Tenancy/TenantIsolationTest.php`: *fail-closed*, lecturas y escrituras aisladas, `tenant_id` del cliente ignorado, HTTP entre tenants, `403 TENANT_MISMATCH`, caché prefijada, *jobs* y canales de *broadcasting*. Se ejecuta en el job `backend` del CI.
- [x] **T-111** Gestión de barberos (API): alta, edición, comisión, activación/desactivación con reasignación de citas futuras; `PlanGate` básico (`free_chair` = 1 barbero). _(RF-04, RN-05, RN-44)_
      → `Application/Identity/ManageBarber.php`, `Http/Controllers/Api/V1/Admin/BarberController.php` y *requests* de alta/edición/baja; baja lógica, reasignación futura detrás de `FutureAppointmentReassigner` (no-op documentado hasta T-130/T-140) y `Domain/Tenancy/PlanGate.php`. Pruebas: `tests/Feature/Admin/BarbersTest.php`, `tests/Unit/Tenancy/PlanGateTest.php`.

> **Estado al 2026-11-23:** **E-02 cerrada.** T-101…T-111 completadas con pruebas automatizadas; `composer quality`
> en verde (Pint, PHPStan 8, Pest **63 pruebas / 251 aserciones**). El *seed* y las migraciones se validaron con
> `migrate:fresh --seed` sobre SQLite. Detalle en `docs/status/E-02-report.md`.

### E-03 Catálogo, horarios y configuración

- [x] **T-120** Migración, CRUD y caché (`t:{tid}:catalog`) de `services` con invalidación explícita. _(RF-05, RN-06)_
      → Migración `services` (nombre, precio, duración, *buffer*, `is_active`), modelo `Service` con `BelongsToTenant`,
      `ManageService` + `ServiceController` (`GET/POST/PATCH`, activar/desactivar) y `EloquentServiceStore` con
      `CatalogCache` (`t:{tenantId}:catalog`, TTL 1 h) invalidada en cada mutación. Baja lógica (RN-05). Pruebas:
      `tests/Feature/Catalog/ServicesTest.php` (CRUD, duplicados, caché, aislamiento y permisos) y
      `tests/Unit/Domain/Catalog/ScheduleWindowTest.php`.
- [x] **T-121** `TenantSettings`: esquema validado (horario de atención, zona horaria, marca, cuadrícula, antelación mínima/máxima, ventana de cancelación, gracia, métodos de pago) + endpoints. _(RF-06, RN-07, RN-10, RN-16, RN-40)_
      → `TenantSettings` amplía el esquema con `business_hours` (7 días, `BusinessDay`/`BusinessHours`) y `brand`
      (`BrandColors`), valida métodos de pago, límites y rangos. `GET/PATCH /api/v1/admin/settings` con
      `UpdateTenantSettings`; el cambio invalida `tenant:domain:{domain}` para que el `TenantRecord` cacheado no quede
      obsoleto. Pruebas: `tests/Feature/Catalog/SettingsTest.php` y `tests/Unit/Tenancy/TenantSettingsTest.php`.
- [x] **T-122** Migraciones y CRUD de `barber_schedules` y `time_blocks` (validación de traslapes y de horario). _(RF-07, RN-09)_
      → Migraciones `barber_schedules` (múltiples franjas por día, índice por barbero/día) y `time_blocks`
      (`quick_block`, `lunch`, `personal`, `vacation`, `other`; UTC; `created_by`). `ManageSchedule` reemplaza el
      horario semanal validando traslapes y que cada franja quepa en el horario de atención del tenant;
      `ManageTimeBlock` valida rango y traslapes por barbero. Endpoints anidados bajo `/admin/barbers/{barber}`.
      Pruebas: `tests/Feature/Catalog/SchedulesTest.php`, `tests/Feature/Catalog/TimeBlocksTest.php`.
- [x] **T-123** *Seeders* de demostración: tenant, administrador, 3 barberos con distintas comisiones, servicios y horarios. _(C-15)_
      → `DatabaseSeeder` idempotente: tenant `demo.fadespace.test`, administrador, 3 barberos (`percentage`,
      `fixed_service`, `chair_rental`), 4 servicios y horarios de lunes a sábado en dos franjas. Verificado con
      `migrate:fresh --seed` y una segunda ejecución de `db:seed` (sin duplicados). Prueba:
      `tests/Feature/Catalog/DatabaseSeederTest.php`.

> **Estado al 2026-12-02:** **E-03 cerrada.** T-120…T-123 completadas con pruebas automatizadas; `composer quality`
> en verde (Pint, PHPStan 8, `composer audit` sin avisos y Pest **95 pruebas / 432 aserciones**). Migraciones y
> *seed* validados con `migrate:fresh --seed` sobre SQLite (idempotencia comprobada). Detalle en
> `docs/status/E-03-report.md`.

### E-04 Disponibilidad y reserva Zero-Login

- [x] **T-130** Migraciones de `customers`, `appointments` y `appointment_services` con los índices obligatorios `(tenant_id, barber_id, scheduled_date, status)`, `(tenant_id, customer_id, scheduled_start)` y `(tenant_id, status, scheduled_start)`. _(RF-14, RF-15, RNF-14)_
      → Migraciones `customers` (teléfono único por tenant, consentimiento, *opt-in* y anonimización), `appointments`
      (estado, fecha local, rango UTC, *snapshot* de precio/*buffer*, referencia e `idempotency_key` única por tenant) y
      `appointment_services` (nombre, precio, duración y *buffer* congelados). Modelos `Customer`, `Appointment` y
      `AppointmentService` con `BelongsToTenant`; *factories* para pruebas.
- [x] **T-131** Dominio: `Money` (`bcmath`), `Phone` (E.164), `TimeRange`, `Clock`. _(C-06, C-18, RN-03)_
      → `Domain/Shared/Money` (dos decimales, `bcmath`, porcentaje *half-up*), `TimeRange` (traslapes y duración) y
      `RateCounter`; se reutiliza `PhoneNumber` (E.164) y el puerto `Clock`. Pruebas: `MoneyTest`,
      `PhoneNumberTest` y `DomainExceptionTest`.
- [x] **T-132** `AvailabilityCalculator` + `SlotGrid` puros (citas, bloqueos, horarios, duración + *buffer*, antelación) con pruebas unitarias exhaustivas. Dep. T-131. _(RF-08, RN-07…RN-10)_
      → `SlotGrid` genera la cuadrícula configurable y `AvailabilityCalculator` cruza horario del barbero, horario del
      tenant, citas activas, bloqueos, *holds* y antelaciones; `ServiceDuration` acumula duración y aplica el mayor
      *buffer* una sola vez. Pruebas: `SlotGridTest` y `AvailabilityCalculatorTest`.
- [x] **T-133** Caso de uso `GetAvailability` + endpoint `GET /public/availability` (consultas indexadas, sin N+1). Dep. T-132. _(RF-08, RNF-02)_
      → `GetAvailability` resuelve servicios y barberos en lote (`ServiceStore::findMany`,
      `ScheduleStore::listForBarbers`, `TimeBlockStore::listForBarbersBetween`) y devuelve franjas UTC agrupadas por
      inicio con los barberos disponibles. Endpoint público `GET /api/v1/public/availability`. Pruebas:
      `tests/Feature/Booking/AvailabilityTest.php`.
- [x] **T-134** `FirstAvailableSelector` ("Primer disponible", desempate por menor carga). _(RF-12, RN-14, ESC-06)_
      → `FirstAvailableSelector` elige la franja más temprana y desempata por menor carga diaria y luego por
      `barber_id`; `selectAt` exige un inicio exacto para confirmar. Pruebas: `FirstAvailableSelectorTest`.
- [x] **T-135** `RedisSlotHoldStore` con *script* Lua atómico (crear, liberar, índice por barbero/día, TTL 180 s). _(RF-09, RN-11, D-04)_
      → `RedisSlotHoldStore` ejecuta un único `EVAL` que comprueba y escribe la franja, el índice por barbero/día y el
      *hold* de sesión; `CacheSlotHoldStore` mantiene el mismo contrato cuando Redis no está configurado (pruebas).
- [x] **T-136** Casos de uso `CreateSlotHold`/`ReleaseSlotHold` y endpoints; la disponibilidad excluye *holds* vivos. Dep. T-135. _(RF-09, ESC-02, ESC-03)_
      → `CreateSlotHold` revalida disponibilidad, reemplaza el *hold* previo de la sesión y publica TTL de 180 s;
      `POST /api/v1/public/holds` y `DELETE /api/v1/public/holds/{hold}` (con `session_id`). La disponibilidad excluye
      *holds* vivos y los vencidos se limpian al consultar. Pruebas: `tests/Feature/Booking/SlotHoldTest.php`.
- [x] **T-137** OTP: `RedisOtpStore` (*hash*, intentos), interfaz `OtpChannel`, `SmsOtpChannel` (proveedor según ADR-006) y `LogChannel` para local; límites 3/h por teléfono y 10/h por IP. _(RF-10, RN-22, RN-23)_
      → `RedisOtpStore` guarda solo el hash, intentos y expiración; `OtpHasher` y `TenantRateCounter` aplican 5
      intentos y los límites 3/h por teléfono y 10/h por IP. `LogOtpChannel` para local y `SmsOtpChannel` (Twilio) para
      producción. Pruebas: `tests/Feature/Booking/OtpTest.php`. El envío real de SMS en *staging* requiere cuenta
      Twilio y presupuesto (D-04, P-15); `scripts/deploy-staging.sh` exige credenciales reales si
      `BOOKING_OTP_CHANNEL=sms`.
- [x] **T-138** Endpoints `otp/request` y `otp/verify`; emisión de token de cliente (*ability* `customer:booking`, dispositivo recordado 30 días). Dep. T-137. _(RF-10, RN-24, ESC-05, ESC-23)_
      → `POST /api/v1/public/otp/request` (202) y `POST /api/v1/public/otp/verify` (201) emiten un token Sanctum con
      *ability* `customer:booking` y TTL de 30 días (`SanctumCustomerAccessTokenIssuer`). `debug_code` solo aparece con
      `booking.otp.debug`.
- [x] **T-139** `CustomerResolver`: *upsert* por teléfono, registro de consentimiento de datos y de *opt-in* de WhatsApp. _(RF-14, RN-25)_
      → `CustomerResolver` normaliza el teléfono, crea o actualiza `customers` por tenant, exige consentimiento y
      registra `whatsapp_opt_in`; expone `CustomerRecord` sin datos sensibles. Pruebas dentro de `OtpTest` y
      `ZeroLoginBookingTest`.
- [x] **T-140** `ConfirmAppointment`: transacción con `SELECT … FOR UPDATE` sobre el barbero, revalidación de traslapes y bloqueos, *snapshot* de servicios, consumo del *hold*, `Idempotency-Key`, auditoría y evento `afterCommit`. Dep. T-130, T-136, T-139. _(RF-11, RN-12, RN-13, RN-15, ESC-01)_
      → `ConfirmAppointment` bloquea al barbero, revalida con `AvailabilityCalculator`, rechaza `SLOT_TAKEN`, crea la
      cita y sus servicios con *snapshot*, audita `appointment.confirmed`, libera el *hold* y publica el evento después
      del *commit*. `Idempotency-Key` obligatoria (máx. 64) y repetición idempotente. Pruebas:
      `tests/Feature/Booking/ZeroLoginBookingTest.php`.
- [x] **T-141** **Prueba de concurrencia:** 50 confirmaciones simultáneas a una misma franja → exactamente 1 éxito y 49 `409`. Dep. T-140. _(RNF-03, ESC-04, C-05)_
      → `tests/Integration/Booking/ConcurrentBookingTest.php` ejecuta 50 confirmaciones y 50 *holds* sobre la misma
      franja con un reloj congelado: 1 éxito y 49 `409` en ambos casos. En SQLite la prueba es secuencial.
      **Validado en E-07 (2026-12-19)** con procesos reales sobre MySQL 8.4.3 y Redis: 1 × 201, 49 × 409 y 1 cita
      (`docs/status/evidence/E-07/concurrency-race.json`); falta repetir la evidencia en *staging* público (T-170).
- [x] **T-142** `AppointmentStateMachine` con transiciones válidas y pruebas de transiciones inválidas. _(RF-15, RN-17, RN-19, ESC-24)_
      → `AppointmentStatus`, `AppointmentSource`, `CancelledBy` y `AppointmentStateMachine` con transiciones
      `pending → confirmed/cancelled`, `confirmed → in_chair/cancelled/no_show` e `in_chair → completed`; transición
      inválida devuelve `INVALID_STATUS_TRANSITION` (409). Pruebas: `AppointmentStateMachineTest`.
- [x] **T-143** Cancelación y reprogramación por el cliente (token) con ventana de cancelación configurable. Dep. T-142. _(RF-13, RN-16, ESC-18)_
      → `CancelAppointment` y `RescheduleAppointment` aplican la ventana `cancel_window_minutes`, validan pertenencia
      al cliente, revalidan la nueva franja y auditan `appointment.cancelled`/`appointment.rescheduled`. Endpoints
      `GET /public/customer/appointments`, `GET .../{appointment}`, `POST .../cancel` y `POST .../reschedule`. Pruebas:
      `tests/Feature/Booking/CustomerCancelTest.php`.
- [x] **T-144** Cancelación por el personal, `MarkNoShow` y sugerencia de `no_show` tras el tiempo de gracia (*job*). Dep. T-142. _(RF-16, RN-20)_
      → Cancelación por administrador/barbero con `cancelled_by`, `MarkNoShow` tras `grace_minutes` (si no,
      `NO_SHOW_TOO_EARLY`), endpoint de sugerencias y comando programado `appointments:suggest-no-show` cada 10 min
      que emite `AppointmentNoShowSuggested` por cita. Pruebas: `StaffCancelNoShowTest`.
- [x] **T-145** Comando programado `appointments:expire-pending` (citas `pending` > 60 min). _(RN-18)_
      → `ExpirePendingAppointments` cancela `pending` vencidas con `cancelled_by=system` y
      `cancel_reason=pending_expired`, audita `appointment.expired` y publica el evento; el comando recorre todos los
      tenants activos y se programa cada minuto sin solaparse. Pruebas: `tests/Feature/Booking/ExpirePendingTest.php`.
- [x] **T-146** Auditoría base: `audit_logs` y *listener* transaccional para inicio de sesión, cambios de comisión/precio, cancelaciones y revocaciones. _(RF-38, RN-46, C-14)_
      → `AuditRecorder`/`DatabaseAuditRecorder` registran login/logout, revocación de dispositivos, cambios de
      barbero/comisión, servicios/precios, configuración, horarios/bloqueos y todas las transiciones de cita
      (`confirmed`, `cancelled`, `rescheduled`, `no_show`, `expired`). Cubierto por las suites de E-02, E-03 y E-04.

> **Estado al 2026-12-04:** **E-04 cerrada.** T-130…T-146 completadas con pruebas automatizadas; `composer quality`
> en verde (Pint, PHPStan 8, `composer audit` sin avisos y Pest **167 pruebas / 882 aserciones**). La prueba de
> concurrencia 50-way corre de forma secuencial sobre SQLite; la validación con procesos reales sobre MySQL/Docker
> queda pendiente. Detalle en `docs/status/E-04-report.md`.

### E-05 Dashboard administrativo

- [x] **T-150** *Layout* Livewire/Alpine, autenticación web del administrador y navegación responsive. Dep. T-108. _(RF-39, RNF-08)_
- [x] **T-151** Vistas de barberos, servicios, horarios y configuración del tenant. Dep. T-111, T-120…T-122. _(RF-04…RF-07)_
- [x] **T-152** Agenda por silla (vista diaria) con creación, movimiento y cancelación manual de citas; reutiliza `ConfirmAppointment`. Dep. T-140, T-143. _(RF-17, RF-39)_
- [x] **T-153** KPIs del día: citas, ocupación por silla, cancelaciones y no-shows. _(RF-39)_
- [x] **T-154** Vista de auditoría filtrable (solo administrador). Dep. T-146. _(RF-38, US-21)_

> **Estado al 2026-12-15:** **E-05 cerrada.** T-150…T-154 completadas con pruebas automatizadas; `composer quality`
> en verde (Pint, PHPStan 8, `composer audit` sin avisos y Pest **204 pruebas / 1035 aserciones**). Se registra
> ADR-011 (Livewire 4 + Alpine) y CC-06 en `01-spec.md` §8.10. Detalle en `docs/status/E-05-report.md`.

### E-06 Página de reserva del cliente (Zero-Login, Blade/Alpine)

> Re-planificada el 2026-11-17 por ADR-005 (CC-02) y confirmada el 2026-11-23 (CC-03). El embudo público se sirve
> con Blade + Alpine; el cliente no usa Flutter y `apps/client_pwa` se eliminó.

- [x] **T-160** Vistas Blade/Alpine de la página de reserva: layout y tema (tokens CSS desde `fadespace_ui`), resolución del tenant por dominio, cliente de API con `Idempotency-Key` y manejo de errores de dominio. Dep. T-012, T-009. _(RF-10, C-10, RNF-06)_
- [x] **T-161** Flujo de reserva server-rendered: servicio(s) → barbero / "Primer disponible" → fecha y franja → *hold* con cuenta regresiva visible (Alpine). Dep. T-133, T-136. _(RF-08, RF-09, RF-12)_
- [x] **T-162** Pantalla de datos (nombre, teléfono, consentimiento), verificación OTP y confirmación de cita; manejo de `SLOT_TAKEN` y `HOLD_EXPIRED` conservando los datos. Dep. T-138, T-140. _(RF-10, RF-11)_
- [x] **T-163** "Mi cita": ver, cancelar y reprogramar; dispositivo recordado (omite OTP). Dep. T-143. _(RF-13, US-04)_
- [~] **T-164** Presupuesto de carga de la página de reserva: ≤ **250 KB** en la primera carga y **TTI ≤ 3 s** en 3G rápida (sustituye los 2 MB/6 s de Flutter Web), automatizado en CI con Lighthouse y verificado en WebPageTest con dispositivo real. _(RNF-06)_
      → **Automatizado en local con Lighthouse CI** (3 corridas: 113.281 B y TTI 1,42–1,57 s en 3G simulada) y job `booking-web` en CI. **Pendiente:** verificación en WebPageTest con dispositivo real o dispensa formal (D-05, P-05; requiere servicio/credenciales externas; T-164 queda `[~]`).
- [x] **T-165** E2E con Playwright sobre la página Blade/Alpine: reserva completa de cliente recurrente en ≤ 15 s. _(RNF-06, ESC-01)_
      → 3 pruebas E2E en Chromium móvil 360×800; reserva recurrente medida en **2.079 ms** (≤ 15.000 ms).

> **Estado al 2026-12-17:** **E-06 cerrada con T-164 parcial.** T-160…T-163 y T-165 completadas con pruebas automatizadas;
> `composer quality` en verde (Pint, PHPStan 8, `composer audit` sin avisos y Pest **211 pruebas / 1130 aserciones**).
> La página Blade/Alpine (`/reservar` y `/mi-cita`) cumple el presupuesto en Lighthouse CI local (113.281 B, TTI ≤ 1,57 s)
> y el flujo E2E completo; queda pendiente la verificación en WebPageTest con dispositivo real para cerrar T-164.
> Detalle en `docs/status/E-06-report.md`.

### E-07 Release F1

- [~] **T-170** ADR-009 y despliegue a *staging*; respaldos diarios de MySQL con restauración probada; TLS. _(RNF-05, RNF-17)_
      → **ADR-009 escrito y aplicado en el repositorio; validado en local:** `compose.yaml` y `compose.staging.yaml`
      (`docker compose config --quiet`), sintaxis de scripts y plantilla Nginx, simulacro `verify-backup-restore.sh`
      en modo `native` (18 tablas, 3.847 filas, 0 discrepancias; rechazo de respaldo alterado por SHA-256), runbooks,
      *timers* systemd y plantilla de entorno. **Pendiente:** construir y levantar el stack en un VPS real (el daemon
      Docker no estaba disponible en la máquina local), desplegar *staging* con DNS/TLS Let's Encrypt, programar
      respaldo/retención/copia externa y validar el monitoreo; por eso T-170 queda `[~]`. Requiere decisiones
      D-02 (VPS/DNS/TLS), D-03 (copia externa/monitoreo) y D-04 (Twilio/OTP real); detalle en P-04 y
      `05-decisiones-y-pendientes.md`.
- [x] **T-171** Pruebas de carga F1 (disponibilidad p95 < 300 ms; confirmación p95 < 600 ms). _(RNF-02)_
      → **k6 v2.4.0 contra MySQL 8.4.3 y Redis reales en local:** disponibilidad 1.000 iteraciones a 50 req/s,
      p95 **84,93 ms** (p99 103,95 ms; errores 0,1 %); confirmación 20 VUs / 400 iteraciones, p95 **413,79 ms**
      (p99 475,55 ms; 0 errores). Carrera 50-way (`booking-race.php`): **1 × 201, 49 × 409, 1 cita en BD**.
      Corregidos la serialización Redis de `TenantRecord` y el orden *lock* → lectura en `ConfirmAppointment`.
      Evidencia en `docs/status/evidence/E-07/` y `docs/status/E-07-report.md`.
- [~] **T-172** Verificación Gherkin F1 (ESC-01…07, 18, 22, 23, 24) y **release gate G3 (F1)**. _(C-16)_
      → **Verificación Gherkin F1 completa:** ESC-01…07, 18, 22, 23 y 24 tienen prueba Pest, E2E Playwright o
      evidencia de carga/concurrencia (incluida la carrera ESC-04 sobre MySQL real). **Pendiente:** la puerta G3
      exige revisión y aprobación humana explícita (C-16; D-01) y la ratificación de ADR-009/ADR-011; no se declara
      aprobada.

> **Estado al 2026-12-19:** **E-07 con T-171 completada y T-170/T-172 parciales.** ADR-009, artefactos de despliegue,
> TLS, respaldo/restauración y runbooks creados y validados en local; pruebas de carga y carrera 50-way en verde
> sobre MySQL 8.4.3/Redis reales. `composer quality` en verde (Pint, PHPStan 8, `composer audit --locked` sin avisos
> y Pest **211 pruebas / 1130 aserciones**). Quedan pendientes el despliegue público en un VPS de *staging* con
> TLS/respaldo programado y la aprobación humana de G3. Detalle en `docs/status/E-07-report.md`.

**Criterio de salida F1:** un tenant de prueba reserva de punta a punta sin overbooking; la suite de aislamiento y la de concurrencia en verde. _(Cubierto en local con MySQL/Redis reales; despliegue público en staging y G3 pendientes.)_

---

## F2 — Tiempo real y movilidad

### E-08 Tiempo real (Laravel Reverb)

- [x] **T-201** Instalar y configurar Reverb (aplicaciones, escalado horizontal con Redis) y Supervisor. Dep. T-008. _(RF-27, RNF-18)_
      → `config/reverb.php` (`REVERB_ALLOWED_ORIGINS`), servicio `reverb` con healthcheck `/up` en
      `compose.yaml`/`compose.staging.yaml`, proxy WebSocket `/app/` en Nginx local y staging, `ext-ev` en
      `infra/docker/php/Dockerfile`, `infra/supervisor/{reverb.conf,supervisord.conf,README.md}` y
      `scripts/deploy-staging.sh` con `REVERB_APP_ID/KEY/SECRET` obligatorios y `REVERB_REPLICAS`.
      Escalado horizontal validado en local con 5 nodos Reverb y Redis Pub/Sub (1.000 conexiones repartidas).
      Evidencia: `docs/status/evidence/E-08/{infra-validation.txt,ws-latency-1000.json}`.
- [x] **T-202** Autorización de canales tenant-scoped: `tenant.{id}.admin`, `tenant.{id}.barber.{id}`, `tenant.{id}.queue`, `tenant.{id}.availability.{id}`. _(RF-27, C-03)_
      → `routes/channels.php` + `Infrastructure/Tenancy/TenantChannelAuthorizer`: admin solo administrador activo
      del tenant; barbero solo su canal (o admin); `queue` para personal, cliente con token y display token del
      tenant; `availability` para personal/cliente y nunca display token; pertenencia y estado activo verificados.
      Pruebas: `tests/Feature/Realtime/ChannelAuthorizationTest.php` (12 pruebas, incluye tokens ajenos y canales inválidos).
- [x] **T-203** Eventos de dominio → *broadcasts* `afterCommit` con *payload* versionado (`version`, `emitted_at`, `tenant_id`): `AppointmentConfirmed`, `AppointmentCancelled`, `AppointmentStatusChanged`, `WalkInQueued`, `QueueUpdated`, `ChairBlocked`, `TransactionRegistered`. _(RF-27, D-05)_
      → 8 clases en `Infrastructure/Realtime/Broadcasts/*` (`ShouldBroadcastNow` + `ShouldDispatchAfterCommit`,
      incluido `AppointmentRescheduled`), registradas en `RealtimeServiceProvider`; `RealtimeBroadcaster` traduce y
      entrega tras el commit; sobre `{version: 1, emitted_at UTC ms, tenant_id, data}` y nombres de cliente
      minimizados (`CustomerDisplayName`). Pruebas: `tests/Feature/Realtime/BroadcastDeliveryTest.php` (10 pruebas,
      incluye fallo de negocio sin broadcast y minimización de teléfono/nombre).
- [x] **T-204** Autorización de canales para token de cliente y *display token*. _(RF-27, RN-29)_
      → middleware `realtime.principal` (`ResolveRealtimePrincipal`) acepta token Sanctum de cliente
      (`customer:booking`, no anonimizado) o display token `fsd_...` (`X-Display-Token`, campo o Bearer);
      tabla/modelo `display_devices` con hash SHA-256, revocación y `last_used_at`, `DisplayDeviceTokens`,
      `DisplayPrincipal` y comando `realtime:display-token`. Pruebas: `ChannelAuthorizationTest` (cliente,
      display token revocado/ajeno y solo canal `queue`) y `SnapshotTest`. La gestión UI/auditoría de
      dispositivos queda en T-243/T-244 (E-11).
- [x] **T-205** Endpoints de *snapshot* (agenda del barbero, fila, disponibilidad) para resincronización tras reconexión. _(RF-28, ESC-21)_
      → `GET /api/v1/realtime/snapshots/barber/{barber}/agenda`, `.../queue` y `.../availability` bajo
      `tenant`/`tenant.active`, con respuestas envueltas en `RealtimePayload::envelope` y permisos
      `TenantChannelAuthorizer`; la fila ordena silla → walk-ins → citas y minimiza datos (RN-29).
      Pruebas: `tests/Feature/Realtime/SnapshotTest.php` (6 pruebas).
- [x] **T-206** Monitor sintético de latencia (`emitted_at` vs. recepción) y pruebas de entrega de eventos. _(RNF-01, RNF-12)_
      → backend `realtime:probe` + `RealtimeProbe` (sobre `realtime.probe`); móvil `RealtimeLatencyMonitor`
      (`received_at - emitted_at`, p50/p95/umbral estricto < 200 ms), `RealtimeEvent.emittedAt` y sonda CLI
      `tool/latency_probe.dart --max-p95=200` (salida 2 si incumple). Pruebas: `ProbeCommandTest` (2),
      `test/realtime_latency_monitor_test.dart` y `BroadcastDeliveryTest`. Medición local: 40/40 eventos,
      p50 **5,043 ms**, p95 **19,293 ms** (`docs/status/evidence/E-08/latency-probe.json`).
- [x] **T-207** Prueba de carga WebSocket: 1.000 conexiones concurrentes con p95 < 200 ms. Dep. T-203. _(RNF-01, RNF-02)_
      → harness Node sin dependencias `tests/Load/ws-latency.mjs` y variante k6 `ws-latency.js` (suscripción a
      `fadespace.probe`, publicación por API HTTP firmada HMAC-SHA256, entrega ≥ 99 %, salida 2 si falla).
      Corrida local en Windows: **1.000/1.000 conexiones, 10.000/10.000 entregas (100 %), p50 18 ms, p95 42 ms,
      p99 52 ms** con 5 nodos Reverb escalados por Redis (límite Windows de ~253 conexiones por proceso
      `stream_select`; en Linux la imagen usa `ext-ev`). Evidencia: `docs/status/evidence/E-08/ws-latency-1000.json`.
      `ws-latency.js` validado con `node --check`; k6 no estaba instalado en la máquina local.
- [x] **T-208** Degradación segura: sondeo cada 15 s cuando falla el WebSocket o Redis. _(RNF-15, ESC-25)_
      → `RealtimeBroadcaster` captura `Throwable`, registra `realtime.broadcast_failed` y devuelve `false` sin
      revertir la operación; `RealtimePollingFallback` móvil sondea de inmediato y cada 15 s en estados no
      conectados, se detiene al conectar, evita solapamientos y notifica errores; la reserva sigue protegida por
      el locking de MySQL (`SELECT ... FOR UPDATE`). Pruebas: `tests/Integration/Resilience/RedisDownTest.php`
      (2 pruebas: cita persistida/auditada con broadcast caído, segundo intento 409 y snapshot disponible;
      broadcaster devuelve falso y registra warning) y `test/realtime_polling_fallback_test.dart`.

> **Estado al 2026-12-25:** **E-08 implementada en local.** T-201…T-208 con código, pruebas y evidencia;
> `composer quality` en verde (Pint, PHPStan nivel 8, `composer audit --locked` sin avisos y Pest
> **243 pruebas / 1487 aserciones**), paquete `fadespace_realtime` con `flutter analyze` limpio y **16 pruebas**
> en verde. Se actualizaron `league/commonmark` 2.10.12→2.11.5 y `predis/predis` 3.8.1→3.8.2 por avisos de
> seguridad del 2026-12-22/25. Límites honestos: la validación de carga y latencia es *loopback* local (no
> staging público), `docker build`/`compose up` y Supervisor no se ejecutaron (daemon Docker ausente), k6 no
> estaba instalado (se usó el harness Node) y T-008 sigue `[~]` por validación en dispositivo real. Detalle en
> `docs/status/E-08-report.md`.

### E-09 Motor de comisiones y transacciones

- [ ] **T-210** Migración de `transactions` (solo inserción, `kind`, *snapshot* de regla, `idempotency_key` único por tenant, índices). _(RF-30, RN-36, RN-37)_
- [ ] **T-211** `CommissionEngine` y estrategias `PercentageStrategy`, `FixedServiceStrategy`, `ChairRentalStrategy`; redondeo *half-up*; pruebas de propiedades (`total = barber + shop`). Dep. T-131. _(RF-29, RN-31…RN-35, ESC-09, ESC-10)_
- [ ] **T-212** `RegisterTransaction` con idempotencia y *snapshot* de comisión. Dep. T-210, T-211. _(RF-30, RN-15, RN-36, ESC-26)_
- [ ] **T-213** `ReverseTransaction` (solo administrador): reverso con montos negativos que referencia la original. Dep. T-212. _(RF-30, RN-37, RN-38, ESC-16)_
- [ ] **T-214** `GetCashSummary`: ingresos brutos por barbero, desglose por método y separación efectivo vs. digital. _(RF-31, RN-39)_
- [ ] **T-215** Vista de caja diaria en el dashboard con actualización en vivo. Dep. T-214, T-203. _(RF-31, US-15)_

### E-10 App del barbero (Modo Silla)

- [ ] **T-220** *Scaffold* de `barber_app` con `fadespace_api`, `fadespace_realtime`, `fadespace_ui` y tema de Modo Silla (objetivos ≥ 48 dp, alto contraste). Dep. T-012. _(RF-19, RNF-07, C-10)_
- [ ] **T-221** Login del barbero (dominio + teléfono + contraseña) con token en almacenamiento seguro y detección de versión mínima (`X-Client-Version`). Dep. T-108. _(RF-03, RNF-19)_
- [ ] **T-222** Agenda diaria en vivo (suscripción a `barber.{id}` + *snapshot* inicial). Dep. T-202, T-205. _(RF-18, US-07)_
- [ ] **T-223** `StartService` (backend) y botón **"Cliente en Silla"** (1 toque, UI optimista); impide dos `in_chair` simultáneos. Dep. T-142. _(RF-19, RN-19, ESC-08)_
- [ ] **T-224** `CompleteAndCharge` (backend): en una sola transacción completa la cita, registra la transacción con su comisión e incrementa `visits_count`. Dep. T-212. _(RF-20, RN-30, ESC-09)_
- [ ] **T-225** UI **"Finalizar y Cobrar"**: selector de método de pago (≤ 2 toques) con retroalimentación háptica. Dep. T-224. _(RF-20, RNF-07)_
- [ ] **T-226** `QuickBlock` (backend y UI): valores predefinidos 15/30/60 min; rechaza traslapes con citas confirmadas. _(RF-21, RN-21, ESC-15)_
- [ ] **T-227** Métricas diarias del barbero (endpoint y pantalla de ganancias del día). Dep. T-214. _(RF-22, US-11)_
- [ ] **T-228** Resiliencia de la app: estados en línea / reconectando / sin conexión, reintentos con la misma `Idempotency-Key`, resincronización con *snapshot*. _(RF-28, RNF-15)_
- [ ] **T-229** Distribución interna (APK/Play interno y TestFlight). _(RNF-08)_

### E-11 *Walk-ins*, fila virtual y Pantalla de TV

- [ ] **T-240** `WalkInPlacer` y `WaitTimeEstimator` puros, con pruebas (hueco que cabe, sin hueco, servicio en curso que se excede). _(RF-23, RF-24, RN-26…RN-28)_
- [ ] **T-241** `AddWalkIn` (caso de uso y endpoint) bajo el mismo *lock* que la reserva, con `Idempotency-Key`. Dep. T-240, T-140. _(RF-23, ESC-12, ESC-13)_
- [ ] **T-242** `RecalculateQueue` (*listener* de cambios de estado) y *snapshot* de fila en Redis (`t:{tid}:queue:{date}`). Dep. T-203. _(RF-24, RN-28)_
- [~] **T-243** Migración `display_devices` y autenticación por *display token* (almacenado como *hash*, revocable). _(RF-25, RN-29)_
      → **Base implementada en E-08 (T-204):** migración `2026_12_25_000001_create_display_devices_table`, modelo `DisplayDevice`, hash SHA-256, revocación (`revoked_at`), `last_used_at`, comando `realtime:display-token`, middleware `realtime.principal` y autorización de canal `queue`/snapshot. Queda `[~]` hasta el cierre formal en E-11 junto con T-244 (gestión y auditoría en dashboard).
- [ ] **T-244** Gestión de dispositivos de TV en el dashboard (crear, ver último acceso, revocar) con auditoría. Dep. T-243 (base de datos y emisión ya disponibles desde E-08). _(RF-25, RN-46)_
- [ ] **T-245** **Pantalla de TV / Kiosco** (Blade + Alpine + Echo): en silla, siguiente, espera estimada; reconexión automática; solo nombre de pila e inicial. Dep. T-204, T-242. _(RF-25, ESC-14)_
- [ ] **T-246** Diálogo "Agregar Walk-in" en la app del barbero. Dep. T-241. _(RF-23, US-12)_
- [ ] **T-247** Registro de *walk-ins* desde el dashboard (recepción). Dep. T-241. _(RF-23)_
- [ ] **T-248** Página web (Blade/Alpine): estado de fila / "mi turno" con espera estimada en vivo. Dep. T-204, T-242. _(RF-26, US-14)_
- [ ] **T-249** Sugerencia visual de `no_show` en la agenda del barbero y acción de confirmación. Dep. T-144. _(RF-16, RN-20)_

### E-12 Release F2

- [ ] **T-250** E2E integrado: cliente reserva → barbero inicia en silla → TV se actualiza → cobro → caja del dashboard. _(RF-19…RF-27)_
- [ ] **T-251** Verificación Gherkin F2 (ESC-08…10, 12…16, 21, 25, 26) y **release gate G3 (F2)**. _(C-16)_

**Criterio de salida F2:** flujo silla → cobro → TV con p95 < 200 ms bajo la carga de referencia; app en distribución interna.

---

## F3 — Automatización y monetización

### E-13 Rescate de huecos muertos

- [ ] **T-301** Migración de `gap_offers` (estados `sent`, `accepted`, `expired`, `cancelled`). _(RF-34)_
- [ ] **T-302** `CustomerCycleAnalyzer`: ciclo promedio entre visitas por cliente (≥ 3 visitas). _(RF-34, RN-41)_
- [ ] **T-303** `GapDetector`: huecos ≥ duración del servicio habitual, por cancelación o baja demanda. _(RF-34)_
- [ ] **T-304** `OfferPolicy`: *opt-in*, ±3 días de ciclo, máximo 1 oferta por semana, ventana 7:00–21:00. _(RN-41, RN-43)_
- [ ] **T-305** `DetectGaps` y `SendGapOffer` (*scheduler* cada 5 min + *listener* de `AppointmentCancelled`). Dep. T-301…T-304, T-310. _(RF-34)_
- [ ] **T-306** `AcceptGapOffer`: reutiliza *hold* + *lock*; la primera aceptación gana y cancela las demás. _(RF-34, RN-42, ESC-19)_
- [ ] **T-307** Dashboard: activar/configurar el rescate y métricas de conversión. _(RF-34)_

### E-14 Notificaciones WhatsApp

- [ ] **T-310** `WhatsAppChannel` (WhatsApp Business API) sobre la abstracción de mensajería; *fallback* a SMS. _(RF-35, OQ-03)_
      → Requiere cuenta/verificación de negocio en Meta (D-11).
- [ ] **T-311** Plantillas aprobadas: confirmación, recordatorio, oferta de hueco; versionado. _(RF-35)_
      → La aprobación de plantillas por Meta tarda semanas; iniciar en F2 (D-11).
- [ ] **T-312** *Opt-in/opt-out*, ventana horaria y límites de envío. _(RF-35, RN-25, RN-43)_
- [ ] **T-313** `notification_logs` y *webhook* de estado de entrega con verificación de firma. _(RF-35)_
- [ ] **T-314** `ScheduleReminders`: recordatorios 24 h y 2 h antes de la cita. _(RF-35)_
- [ ] **T-315** Paquetes prepagados de mensajes (`tenant_addons`) con descuento de saldo. _(RF-35, RF-37)_

### E-15 Cierre de caja y liquidación avanzada

- [ ] **T-320** Migraciones de `cash_closings` y `cash_closing_barbers`. _(RF-32)_
- [ ] **T-321** `CashClosingCalculator`: bruto, comisión, parte del local y **descuento de alquiler** por jornada (`chair_rental`). Dep. T-211. _(RF-32, RN-35, ESC-11)_
- [ ] **T-322** `CloseCashRegister`: efectivo contado vs. esperado, congelamiento (`settled_at`), irreversible, auditoría y evento `CashClosed`. Dep. T-321. _(RF-32, RN-38, RN-39, ESC-17)_
- [ ] **T-323** Vistas de cierre de caja y liquidación por barbero en el dashboard (exportable). _(RF-32, US-16, US-17)_
- [ ] **T-324** Liquidación del barbero visible en la app (día y periodo). _(RF-32, RF-22)_
- [ ] **T-325** Reportes financieros por periodo y exportación CSV. _(RF-33)_

### E-16 Suscripciones SaaS

- [ ] **T-330** Migración de `subscriptions` y `PlanGate`: límites y *features* por plan (matriz validada en OQ-01). _(RF-36, RF-37, RN-44, ESC-20)_
      → Antes de implementar hay que validar precios, tramos y límites de `enterprise` con negocio (D-09; `01-spec.md` §9).
- [ ] **T-331** **ADR-008** e integración con la pasarela de pagos; *webhooks* con verificación de firma. _(RF-36, OQ-04)_
      → Requiere elegir pasarela y escribir ADR-008 (D-08).
- [ ] **T-332** Estados `active`/`past_due`/`canceled`, periodo de gracia y suspensión del tenant; `EnforcePlanLimits`. Dep. T-330, T-331. _(RF-36, RF-37, RN-45)_
- [ ] **T-333** *Onboarding* autoservicio: alta de tenant, administrador, servicios y horarios iniciales. _(RF-01, RF-36)_
- [ ] **T-334** Activación de add-ons por tenant (WhatsApp). _(RF-37)_

### E-17 Privacidad, calidad y convergencia

- [ ] **T-340** Historial de servicios del cliente en la página web. _(RF-40, US-22)_
- [ ] **T-341** Exportación y anonimización de datos del cliente a solicitud del titular. _(RF-41, RNF-11)_
      → Requiere política de privacidad, retención y texto de consentimiento (D-10).
- [ ] **T-342** Revisión de seguridad (checklist OWASP ASVS nivel 2 básico) y prueba de penetración básica. _(RNF-10)_
- [ ] **T-343** Pasada de accesibilidad y 360 px en apps y página web (escala de texto 1,3×, contraste). _(RNF-08, RNF-09)_
- [ ] **T-344** Pruebas finales de carga y resiliencia (Redis caído, reconexión masiva de WebSockets). _(RNF-01, RNF-15)_
- [ ] **T-345** README, *runbooks*, OpenAPI final y prueba de restauración de respaldo. _(RNF-17, RNF-19, C-17)_
- [ ] **T-346** Convergencia **G4**: todos los escenarios Gherkin verificados, trazabilidad completa y cierre del backlog. _(C-02, C-16)_

**Criterio de salida F3:** todos los escenarios ESC-01…ESC-26 verificados; suscripciones cobrando; G4 aprobada.

---

## Backlog posterior (v1.1+)

- Multi-sucursal.
- Inventario y comisiones por venta de productos.
- Propinas, descuentos y servicios adicionales al cobrar.
- Notificaciones *push* nativas (FCM/APNs) para el barbero.
- Pagos o depósitos en línea de la cita por el cliente.
- Servicios habilitados y duraciones por barbero.
- Panel de plataforma (*super-admin*) de Bloxysoft.
- Reportes avanzados y tablero de retención de clientes.

---

## Registro de cambios

| Versión | Fecha | Cambio |
|---|---|---|
| 1.0 | 2026-11-14 | Versión inicial de la lista de tareas y trazabilidad. |
| 1.1 | 2026-11-17 | Cierre de E-01: T-007 aprobada (G1/G2); T-160…T-165 re-planificadas a Blade/Alpine por ADR-005; alta de T-100 para validar Docker y CI remoto (traslado de T-010/T-011). |
| 1.2 | 2026-11-17 | **T-100 completada:** T-010 y T-011 pasan a `[x]` tras validar Docker Compose, migraciones/*seed*, CI remoto verde y protección de `main` en GitHub. |
| 1.3 | 2026-11-23 | **E-02 cerrada:** T-101…T-111 en `[x]`; suite de aislamiento multi-tenant y gestión de barberos por API. |
| 1.4 | 2026-12-02 | **E-03 cerrada:** T-120…T-123 en `[x]`; catálogo con caché invalidable, configuración validada, horarios, bloqueos y *seed* demo idempotente. |
| 1.5 | 2026-12-04 | **E-04 cerrada:** T-130…T-146 en `[x]`; disponibilidad, *holds*, OTP Zero-Login, confirmación con *locking*/idempotencia, cancelación/reprogramación, *no-show*, expiración de pendientes, auditoría y prueba 50-way secuencial. |
| 1.6 | 2026-12-17 | **E-05 y E-06:** T-150…T-154 en `[x]` y T-160…T-163/T-165 en `[x]`; **T-164 en `[~]`** (Lighthouse CI local y job `booking-web` en verde local; WebPageTest con dispositivo real pendiente). Página de reserva Blade/Alpine, Mi cita, E2E Playwright y presupuesto de carga. |
| 1.7 | 2026-12-25 | **E-08 implementada en local:** T-201…T-208 en `[x]` (Reverb + escalado Redis + Supervisor, canales tenant-scoped, 8 broadcasts `afterCommit` versionados, display token y auth de canales, snapshots, monitor sintético p95 19,293 ms, carga 1.000 conexiones p95 42 ms, degradación segura con sondeo 15 s). `composer quality` con Pest 243/1487; `fadespace_realtime` 16 pruebas; auditoría limpia tras actualizar `league/commonmark` y `predis/predis`. Límites y pendientes en `docs/status/E-08-report.md`. |
| 1.8 | 2026-12-27 | **Registro único de decisiones y pendientes:** enlace a `05-decisiones-y-pendientes.md`; referencias D-01…D-11/P-05 en T-008, T-137, T-164, T-170 y T-172; T-141 refleja la validación 50-way sobre MySQL/Redis de E-07; T-243 pasa a `[~]` porque migración, hash, revocación y `realtime:display-token` ya existen desde E-08 (T-204); notas de dependencia en T-244, T-310, T-311, T-330, T-331 y T-341. |
