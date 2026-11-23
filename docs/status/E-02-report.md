# Informe de cierre — E-02 «Multi-tenancy e identidad»

**Épica:** E-02 · **Fase:** F1 — MVP Core
**Fecha de cierre:** 2026-11-23
**Autor:** Diego Alejandro Zamora Gallego
**Alcance:** T-101 … T-111 de `docs/03-tasks.md`
**Estado:** E-02 cerrada con pruebas automatizadas y validación local (SQLite); ver §5

---

## 1. Resumen ejecutivo

| Estado | Tareas |
|---|---|
| Completadas y verificadas | **11** — T-101…T-111 |
| Con evidencia parcial | 0 |

E-02 entrega la base multi-tenant y de identidad sobre la que se apoyan las épicas siguientes:

- aislamiento **fail-closed** por `tenant_id` (ADR-001), resuelto exclusivamente desde el `Host`;
- autenticación de personal con Sanctum, tokens ligados al tenant y `403 TENANT_MISMATCH` (ADR-002);
- gestión de barberos por API, con baja lógica y `PlanGate` básico;
- suite de aislamiento que cubre HTTP, caché, colas y canales de *broadcasting*.

**Verificación ejecutada:** Pint limpio, PHPStan nivel 8 sin errores y Pest **63 pruebas / 251 aserciones** en verde.
Las migraciones y el *seed* se validaron con `migrate:fresh --seed` y el comando `tenant:create` sobre SQLite.

**Cambio de alcance CC-03 (2026-11-23):** el cliente **no usa Flutter**; su entrada es la página liviana
Blade/Alpine (ADR-005). Flutter queda solo para la app del barbero y `mobile/apps/client_pwa` se elimina del
monorepo. Registrado en `01-spec.md` §14, `02-plan.md` §14 y ADR-005.

---

## 2. Detalle por tarea

### T-101 — Migración, modelo y *factory* de `tenants` ✅

- `backend/database/migrations/0001_01_01_000000_create_tenants_table.php`: `id` UUID, dominio único, nombre
  comercial, plan, estado, `settings` JSON y timestamps.
- `App\Infrastructure\Persistence\Eloquent\Models\Tenant` + `TenantFactory`.
- Dominio en `App\Domain\Tenancy\TenantDomain` (minúsculas, 3–253 caracteres, admite subdominios con puntos).
- `Plan`, `TenantStatus`, `TenantSettings` y excepciones `TenantNotFound`, `TenantSuspended`, `TenantNotResolved`.
- Pruebas: `tests/Feature/Tenancy/ResolveTenantTest.php`, `tests/Unit/Tenancy/TenantSettingsTest.php`.

### T-102 — `BelongsToTenant` + `TenantScope` global ✅

- `Infrastructure/Persistence/Eloquent/Concerns/BelongsToTenant.php`.
- `TenantScope` **fail-closed**: sin tenant en contexto lanza `TenantNotResolved`; no existe consulta “sin filtro”
  accidental.
- Al crear, `tenant_id` se toma del contexto y **sobrescribe** cualquier valor enviado por el cliente. Solo se acepta
  un `tenant_id` explícito cuando no hay contexto (provisión interna con `forceFill`).
- `tenant_id` no es *fillable*.
- Pruebas: `tests/Integration/Tenancy/TenantIsolationTest.php`.

### T-103 — `ResolveTenant` y `EnsureTenantActive` ✅

- `Infrastructure/Tenancy/ResolveTenant.php` resuelve el tenant **solo desde el `Host`**; cabeceras y *payload* del
  cliente se ignoran. Cachea `tenant:domain:{domain}` y valida el formato del dominio antes de consultar.
- `Http/Middleware/EnsureTenantActive.php` responde `TENANT_SUSPENDED` o `TENANT_NOT_FOUND` con el contrato
  `{code,message,details}`.
- El orden de middleware se fijó para que `ResolveTenant` y `EnsureTenantActive` se ejecuten **antes** de
  `auth:sanctum` (ver §5.2).
- Pruebas: `tests/Feature/Tenancy/ResolveTenantTest.php`.

### T-104 — `TenantContext` y propagación a *jobs* ✅

- `Infrastructure/Tenancy/TenantContext.php` registrado como *scoped*: se reinicia entre peticiones y jobs.
- `TenantAwareJob` restaura el tenant al inicio del *job* y libera el contexto al terminar.
- Prueba: «restaura y libera el contexto al ejecutar un job» en `TenantIsolationTest`.

### T-105 — `TenantCache` con prefijo obligatorio ✅

- `Infrastructure/Tenancy/TenantCache.php` prefija claves y *locks* con `t:{tenantId}:`.
- Prueba: dos tenants escriben la misma clave lógica y obtienen valores distintos; sin contexto no hay colisión.

### T-106 — Comando `tenant:create` ✅

- `Console/Commands/CreateTenantCommand.php` + `Application/Tenancy/ProvisionTenant.php`,
  `ProvisionTenantInput`, `TenantDraft`, `ProvisionedTenant` y el puerto `TenantStore`.
- Crea tenant y administrador inicial en una transacción, valida dominio y teléfono E.164 y aplica los valores por
  defecto de `TenantSettings` (`America/Bogota`, `COP`, `es_CO`, cuadrícula 15 min, antelación 30 min / 30 días,
  cancelación 60 min, gracia 15 min, métodos de pago locales).
- Pruebas: `tests/Feature/Tenancy/ProvisionTenantTest.php`; verificación manual en §4.

### T-107 — Migración de `users` y Sanctum ✅

- `0001_01_01_000000_create_users_table.php` reescrita sobre la línea base pre-release:
  `tenant_id` (FK), teléfono E.164, rol, `commission_type`, `commission_rate`, `is_active`, `last_login_at` e
  índices; `UNIQUE(tenant_id, phone)`.
- Sanctum **4.5.0** instalado; `config/sanctum.php` y migración `personal_access_tokens` publicados.
- Token con *ability* `staff`, TTL 90 días y nombre de dispositivo.

### T-108 — Autenticación del personal ✅

- `Application/Identity/AuthenticateStaff.php` + `Http/Controllers/Api/V1/Staff/AuthController.php`.
- Endpoints: `POST /api/v1/auth/login`, `POST /api/v1/auth/logout`, `GET /api/v1/auth/me`,
  `GET /api/v1/auth/devices` y `DELETE /api/v1/auth/devices/{device}`.
- *Throttle* `staff-login`: 5 intentos/minuto por tenant + IP + teléfono.
- El login registra el evento en `audit_logs`; el logout revoca el token actual y la baja de dispositivo revoca el
  token indicado del mismo usuario.
- Pruebas: `tests/Feature/Auth/StaffAuthTest.php` (credenciales inválidas, tenant distinto, expiración, revocación,
  `me` y *throttling*).

### T-109 — *Policies* por rol y pertenencia al tenant ✅

- `Http/Policies/StaffPolicy.php`: solo un administrador activo gestiona barberos; cada barbero puede verse a sí
  mismo.
- `Http/Middleware/EnsureStaffToken.php`: `TENANT_MISMATCH`, `STAFF_INACTIVE`, `INSUFFICIENT_ABILITY` y
  `UNAUTHENTICATED` con el formato de error común.
- Pruebas: `tests/Feature/Auth/RolePermissionsTest.php`, `StaffAuthTest.php`.

### T-110 — Suite de aislamiento multi-tenant ✅

`tests/Integration/Tenancy/TenantIsolationTest.php` verifica:

1. consulta sin tenant → `TenantNotResolved` (*fail-closed*);
2. lecturas Eloquent aisladas entre dos tenants;
3. `tenant_id` enviado por el cliente se ignora al escribir;
4. un administrador no puede leer un recurso de otro tenant por HTTP (`404 STAFF_NOT_FOUND`);
5. token de un tenant usado en otro dominio → `403 TENANT_MISMATCH`;
6. autenticación correcta con el contexto de tenant limpio;
7. claves y valores de caché aislados con el prefijo `t:{tenantId}:`;
8. *job* restaura el contexto y lo libera al terminar;
9. canales de *broadcasting* de otro tenant se deniegan.

Se ejecuta en el job `backend` del CI junto al resto de Pest.

### T-111 — Gestión de barberos por API ✅

- `Application/Identity/ManageBarber.php`, `CreateBarberInput`, `UpdateBarberInput`, `StaffDraft`, `StaffRecord` y
  puertos `StaffStore`, `PasswordHasher`, `FutureAppointmentReassigner`, `AuditRecorder`, `TransactionManager`.
- `Http/Controllers/Api/V1/Admin/BarberController.php`: listar, crear, ver, editar, activar y desactivar.
- Baja lógica (`is_active = false`) con historial; la reasignación de citas futuras queda detrás de
  `FutureAppointmentReassigner` y hoy es un **no-op documentado** hasta que existan citas (T-130/T-140).
- `Domain/Tenancy/PlanGate.php`: `free_chair` limita a 1 barbero activo; `pro_barbershop` y `enterprise` no limitan.
- Pruebas: `tests/Feature/Admin/BarbersTest.php`, `tests/Unit/Tenancy/PlanGateTest.php`.

---

## 3. Arquitectura y decisiones aplicadas

- **Domain** sin framework; **Application** sin HTTP/Eloquent/Fachadas; Eloquent y Sanctum solo en
  **Infrastructure**. `tests/Architecture/LayersTest.php` sigue en verde.
- Puertos en `Application` (`TenantStore`, `StaffStore`, `AccessTokenIssuer`, `PasswordHasher`,
  `FutureAppointmentReassigner`, `AuditRecorder`, `TransactionManager`, `Clock`) con adaptadores en `Infrastructure`.
- **ADR-001:** esquema compartido + `TenantScope` *fail-closed*. El tenant se resuelve solo por `Host`; ningún
  encabezado o campo del cliente puede cambiarlo.
- **ADR-002:** Sanctum con tokens ligados al tenant. El token de otro dominio responde `403 TENANT_MISMATCH` sin
  filtrar datos; las consultas de negocio siguen bajo `TenantScope`.
- **Auditoría mínima:** `audit_logs` se implementa ahora con los eventos de identidad; T-146 la ampliará al resto de
  casos de uso.
- **CC-03:** no hay app Flutter del cliente. Se eliminó `mobile/apps/client_pwa`; el workspace Flutter queda con
  `apps/barber_app` y los cuatro paquetes compartidos. El cliente usa la página liviana de ADR-005.

---

## 4. Verificación ejecutada

### Backend

```text
pint --test                         → passed
phpstan analyse (nivel 8)           → passed, errors: 0
php artisan test --compact          → 63 pruebas / 251 aserciones, todas en verde
```

### Migraciones, seed y provisión

Docker no estaba disponible en la máquina (`dockerDesktopLinuxEngine` no responde), así que la validación se hizo
con PHP 8.4 local y una base **SQLite** temporal:

```text
php artisan migrate:fresh --seed --force
  → tenants, users, cache, jobs, audit_logs y personal_access_tokens
  → DatabaseSeeder crea demo.fadespace.test + administrador

php artisan tenant:create --domain=verificacion.fadespace.test --name="Barbería Verificación" \
  --plan=pro_barbershop --admin-name="Admin Verificación" \
  --admin-phone=+573001112233 --admin-password="ClaveSegura123!"
  → Tenant creado: Barbería Verificación (verificacion.fadespace.test) con administrador #2.
```

`db:seed` se ejecutó dos veces para comprobar que es idempotente (la segunda no duplica el administrador).

### Móvil

```text
flutter pub get                     → dependencias resueltas (workspace de 5 paquetes)
flutter analyze                     → No issues found!
melos exec --dir-exists=test -- flutter test → SUCCESS (5 paquetes, 23 pruebas)
```

La eliminación de `client_pwa` reduce el workspace de 6 a 5 paquetes y retira sus 2 pruebas.

---

## 5. Defectos reales encontrados y corregidos

1. **`Host` no se podía fijar en las pruebas.** El cliente de Laravel reconstruye `Host` desde la URL, así que
   `withHeader('Host', …)` no llegaba al middleware. Se añadió `Tests\TestCase::withTenantHost()`, que construye la
   URL absoluta con el dominio del tenant.
2. **Orden de middleware incorrecto.** La lista de prioridad de Laravel colocaba `auth:sanctum` antes de
   `ResolveTenant`, de modo que Sanctum buscaba al usuario sin tenant en contexto (habría fallado en producción con
   el contexto limpio). Se fijó `ResolveTenant` y `EnsureTenantActive` antes de `AuthenticatesRequests`.
3. **Token de otro tenant devolvía `401` en lugar de `403`.** La relación `tokenable` de Sanctum aplicaba
   `TenantScope` y no encontraba al dueño del token. Se añadió `TenantAwarePersonalAccessToken`, que resuelve
   únicamente al dueño del token sin *scope*; el aislamiento de negocio no cambia. Así `EnsureStaffToken` puede
   responder `403 TENANT_MISMATCH` como exige ADR-002.
4. **El `DatabaseSeeder` no asignaba `tenant_id`.** Usaba `WithoutModelEvents`, lo que desactivaba el *hook*
   `creating` de `BelongsToTenant`; el insert fallaba por `NOT NULL`. Se retiró el trait y el *seed* funciona.
5. **Los *policies* devolvían un 403 sin formato de error.** Se añadió el *renderer* de
   `AccessDeniedHttpException` para responder `{code: "FORBIDDEN", message, details}`.
6. **Reutilización del usuario autenticado entre peticiones de prueba.** El guard cacheaba el usuario de la petición
   anterior; `Tests\TestCase::call()` limpia los guards antes de cada petición, igual que un proceso HTTP real.
7. **Dominios con puntos rechazados.** `TenantDomain` solo aceptaba una etiqueta; se corrigió para admitir *hosts*
   completos de 3–253 caracteres.

---

## 6. Límites y pendientes explícitos

| Elemento | Estado | Dónde se cierra |
|---|---|---|
| Reasignación de citas futuras al desactivar un barbero | No-op documentado: aún no existe la tabla de citas | T-130/T-140 |
| UI de gestión de barberos (Livewire) | Fuera de E-02; la API está lista | T-151 |
| Aislamiento aplicado a citas y finanzas | La suite cubre identidad, caché, colas y canales | T-202 y suites de F2 |
| Revisión OWASP ASVS y endurecimiento TLS/WSS | Autenticación y *throttle* implementados | T-342 |
| Auditoría completa de casos de uso | `audit_logs` cubre identidad | T-146 |
| Validación sobre MySQL/Docker | No disponible el motor Docker; se usó SQLite | Repetir `migrate:fresh --seed` en el stack de `compose.yaml` |

---

## 7. Inventario de archivos principales

```text
backend/
  app/Domain/Tenancy/{Plan,PlanGate,TenantDomain,TenantSettings,TenantStatus,Exceptions/*}
  app/Domain/Identity/{Role,CommissionType,Exceptions/*}
  app/Domain/Shared/{Clock,PhoneNumber,TenantId,DomainException}
  app/Application/Tenancy/{ProvisionTenant,ProvisionTenantInput,TenantDraft,TenantRecord,ProvisionedTenant,Ports/TenantStore}
  app/Application/Identity/{AuthenticateStaff,ManageBarber,*Input,StaffRecord,StaffDraft,StaffSession,Ports/*}
  app/Application/Shared/{AuditRecorder,TransactionManager}
  app/Infrastructure/Tenancy/{ResolveTenant,TenantContext,TenantScope,TenantCache,TenantAwareJob,TenantChannelAuthorizer,EloquentTenantStore,TenancyServiceProvider}
  app/Infrastructure/Identity/{EloquentStaffStore,LaravelPasswordHasher,SanctumAccessTokenIssuer,TenantAwarePersonalAccessToken,NullFutureAppointmentReassigner,IdentityServiceProvider}
  app/Infrastructure/Persistence/Eloquent/Concerns/BelongsToTenant.php
  app/Infrastructure/Persistence/Eloquent/Models/{Tenant,User}.php
  app/Http/Controllers/Api/V1/{Staff/AuthController,Admin/BarberController}
  app/Http/Middleware/{EnsureStaffToken,EnsureTenantActive}
  app/Http/Policies/StaffPolicy.php
  app/Http/Requests/Api/V1/Admin/*  ·  app/Http/Resources/{StaffResource,TenantResource,DeviceTokenResource}
  app/Console/Commands/CreateTenantCommand.php
  app/Infrastructure/Observability/DatabaseAuditRecorder.php
  database/migrations/{tenants,users,audit_logs,personal_access_tokens}
  database/factories/{TenantFactory,UserFactory}.php  ·  database/seeders/DatabaseSeeder.php
  tests/{Feature,Integration,Unit}/**  ·  tests/Support/RecordingTenantJob.php
docs/
  adr/ADR-001, ADR-002, ADR-005 (enmienda CC-03), ADR-007
  01-spec.md · 02-plan.md · 03-tasks.md · 04-traceability.md
mobile/
  apps/barber_app/** · packages/**   (apps/client_pwa eliminada, CC-03)
```

---

## 8. Control de cambios del informe

| Versión | Fecha | Cambio |
|---|---|---|
| 1.0 | 2026-11-23 | Informe inicial de cierre de E-02: T-101…T-111 completadas, verificación local y defectos corregidos. Incluye CC-03 (el cliente no usa Flutter; se elimina `client_pwa`). |
