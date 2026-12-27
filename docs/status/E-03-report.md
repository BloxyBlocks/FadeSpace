# Informe de cierre — E-03 «Catálogo, horarios y configuración»

**Épica:** E-03 · **Fase:** F1 — MVP Core
**Fecha de cierre:** 2026-12-02
**Autor:** Diego Alejandro Zamora Gallego
**Alcance:** T-120 … T-123 de `docs/03-tasks.md`
**Estado:** E-03 cerrada con pruebas automatizadas y validación local (SQLite); ver §5

---

## 1. Resumen ejecutivo

| Estado | Tareas |
|---|---|
| Completadas y verificadas | **4** — T-120…T-123 |
| Con evidencia parcial | 0 |

E-03 entrega la configuración operativa que consumirán la disponibilidad y la agenda de F1:

- catálogo de servicios con baja lógica y caché por tenant (`t:{tenantId}:catalog`) invalidada en cada mutación;
- configuración del tenant validada en dominio: horario de atención, zona horaria, marca, cuadrícula de franjas,
  antelación mínima/máxima, ventana de cancelación, gracia y métodos de pago;
- horario semanal por barbero con múltiples franjas por día, validado contra el horario de atención y sin traslapes;
- bloqueos de tiempo en UTC, con motivos tipificados y validación de traslapes por barbero;
- *seed* de demostración idempotente con tenant, administrador, tres barberos con comisiones distintas, servicios y
  horarios.

**Verificación ejecutada:** Pint limpio, PHPStan nivel 8 sin errores, `composer audit` sin avisos y Pest
**95 pruebas / 432 aserciones** en verde. Las migraciones y el *seed* se validaron con `migrate:fresh --seed` y una
segunda ejecución de `db:seed` sobre SQLite.

**Base de partida:** 63 pruebas / 251 aserciones al cierre de E-02. E-03 añade 32 pruebas y 181 aserciones.

---

## 2. Detalle por tarea

### T-120 — Catálogo de servicios con caché invalidable ✅

- Migración `2026_12_02_000001_create_services_table.php`: `tenant_id`, nombre, precio `DECIMAL(10,2)`, duración,
  *buffer*, `is_active` e índice `(tenant_id, is_active)`.
- Modelo `App\Infrastructure\Persistence\Eloquent\Models\Service` con `BelongsToTenant`.
- Dominio `App\Domain\Catalog\ScheduleWindow`, excepciones `DuplicateService` y `ServiceNotFound`.
- Aplicación `ManageService` + `CreateServiceInput`, `UpdateServiceInput`, `ServiceDraft`, `ServiceRecord` y el puerto
  `ServiceStore`. Normaliza el precio a dos decimales, exige nombre único sin distinguir mayúsculas, duración
  1–480 min y *buffer* 0–120 min.
- Infraestructura `EloquentServiceStore` + `CatalogCache`: los listados activos se cachean con la clave
  `t:{tenantId}:catalog` (TTL 1 h, configurable en `tenancy.catalog_cache_ttl`) y toda alta, edición o cambio de
  estado invalida la clave. Los listados administrativos con inactivos no se cachean.
- HTTP `ServiceController`: `GET/POST /api/v1/admin/services`, `GET/PATCH /api/v1/admin/services/{service}` y
  `POST /api/v1/admin/services/{service}/activate|deactivate`. Baja lógica (RN-05), nunca borrado físico.
- Pruebas: `tests/Feature/Catalog/ServicesTest.php` (CRUD, duplicados, caché e invalidación, aislamiento entre
  tenants y permisos) y `tests/Unit/Domain/Catalog/ScheduleWindowTest.php`.

### T-121 — Configuración del tenant validada ✅

- `TenantSettings` amplía el esquema JSON con:
  - `business_hours`: exactamente 7 días (`0` domingo … `6` sábado), cada uno con `is_open`, `opens_at` y
    `closes_at` en `HH:MM`; por defecto domingo cerrado y lunes–sábado de 09:00 a 19:00.
  - `brand`: `primary_color`, `secondary_color` y `accent_color` en `#RRGGBB` (`BrandColors`).
  - `timezone`, `currency`, `locale`, `slot_grid_minutes` (5/10/15/20/30), `min_advance_minutes`,
    `max_advance_days`, `cancel_window_minutes`, `grace_minutes` y `payment_methods`
    (`cash`, `nequi`, `daviplata`, `card`, `transfer`).
- Value objects `BusinessDay` y `BusinessHours`: validan formato, día, orden apertura/cierre y cobertura de los siete
  días; `BusinessDay::contains()` comprueba si una franja cabe en el horario.
- Aplicación `UpdateTenantSettings`: mezcla solo claves permitidas, revalida el objeto completo y audita
  `settings.updated`.
- HTTP `SettingsController`: `GET/PATCH /api/v1/admin/settings` con `UpdateTenantSettingsRequest` y
  `TenantSettingsResource`.
- La actualización invalida `tenant:domain:{domain}` porque `ResolveTenant` cachea el `TenantRecord` completo; sin
  esa invalidación, el cambio tardaría hasta el TTL en reflejarse.
- Pruebas: `tests/Feature/Catalog/SettingsTest.php` y `tests/Unit/Tenancy/TenantSettingsTest.php`.

### T-122 — Horarios por barbero y bloqueos de tiempo ✅

- Migración `2026_12_02_000002_create_barber_schedules_table.php`: `tenant_id`, `barber_id`, `weekday`,
  `start_time`, `end_time` e índice `(tenant_id, barber_id, weekday)`. Admite **varias franjas por día**.
- Migración `2026_12_02_000003_create_time_blocks_table.php`: `tenant_id`, `barber_id`, `starts_at`, `ends_at`
  (UTC), `reason`, `created_by` e índice `(tenant_id, barber_id, starts_at)`.
- Modelos `BarberSchedule` y `TimeBlock` con `BelongsToTenant`; enum `TimeBlockReason`
  (`quick_block`, `lunch`, `personal`, `vacation`, `other`).
- Aplicación `ManageSchedule`: reemplaza el horario semanal en una transacción, valida que cada franja quepa en el
  horario de atención del tenant y que no haya traslapes el mismo día. `ManageTimeBlock`: valida inicio < fin,
  traslapes por barbero y normaliza a UTC en persistencia y lectura.
- HTTP anidado bajo `/api/v1/admin/barbers/{barber}`:
  - `GET/PUT/DELETE .../schedules` (consultar, reemplazar, vaciar);
  - `GET/POST .../time-blocks` y `DELETE .../time-blocks/{block}`.
- Ambas operaciones registran auditoría (`schedule.updated`, `schedule.cleared`, `time_block.created`,
  `time_block.deleted`).
- Pruebas: `tests/Feature/Catalog/SchedulesTest.php` (reemplazo, traslapes, límites del horario, vaciado,
  aislamiento y permisos) y `tests/Feature/Catalog/TimeBlocksTest.php` (UTC, traslapes, validación, filtros,
  pertenencia y permisos).

### T-123 — *Seed* de demostración idempotente ✅

- `DatabaseSeeder` crea o reutiliza:
  - tenant `demo.fadespace.test` («FadeSpace Demo», plan `pro_barbershop`);
  - administrador `+573001234567`;
  - tres barberos con comisiones distintas: `percentage` 35 %, `fixed_service` $8.000 y `chair_rental` $25.000;
  - cuatro servicios: corte clásico, corte + barba, barba y corte niño;
  - horarios de lunes a sábado en dos franjas (09:00–13:00 y 14:00–19:00).
- Todas las entidades usan `firstOrCreate` o búsqueda previa; una segunda ejecución no duplica registros.
- El contexto de tenant se fija durante el *seed* y se libera en `finally`.
- Prueba: `tests/Feature/Catalog/DatabaseSeederTest.php`.

---

## 3. Arquitectura y decisiones aplicadas

- **Domain** sin framework; **Application** sin HTTP/Eloquent; Eloquent, caché y HTTP solo en las capas
  correspondientes. `tests/Architecture/LayersTest.php` sigue en verde.
- Nuevos puertos en `Application/Catalog` (`ServiceStore`, `ScheduleStore`, `TimeBlockStore`) con adaptadores en
  `Infrastructure/Catalog`.
- **RN-05:** los servicios se desactivan; no existe endpoint de borrado.
- **RN-06:** el catálogo cacheado guarda el *snapshot* de precio y duración que consumirá la reserva.
- **RN-07/RN-10:** la cuadrícula, las antelaciones y el horario de atención viven en `TenantSettings` y se validan al
  construir el objeto, de modo que un JSON inválido no llega a la base de datos.
- **RN-09:** los traslapes se rechazan tanto en horarios como en bloqueos; la intersección con citas se completará en
  T-132/T-140.
- **RN-16/RN-40:** la ventana de cancelación y los métodos de pago forman parte del esquema validado.
- **Permisos:** `StaffPolicy` incorpora `manageServices`, `manageSettings` y `manageSchedules`; solo un administrador
  activo puede mutar catálogo, configuración y horarios/bloqueos.
- **Caché:** `CatalogCache` reutiliza `TenantCache`, por lo que la clave efectiva es `t:{tenantId}:catalog`; la
  configuración invalida además `tenant:domain:{domain}`.

---

## 4. Endpoints añadidos

Todos bajo `auth:sanctum` + `staff.token`, con resolución previa de tenant por `Host`:

| Método | Ruta | Propósito |
|---|---|---|
| `GET` | `/api/v1/admin/settings` | Configuración actual del tenant |
| `PATCH` | `/api/v1/admin/settings` | Actualización parcial validada |
| `GET` | `/api/v1/admin/services` | Listado (`?include_inactive=1` para administración) |
| `POST` | `/api/v1/admin/services` | Alta de servicio |
| `GET` | `/api/v1/admin/services/{service}` | Detalle |
| `PATCH` | `/api/v1/admin/services/{service}` | Edición |
| `POST` | `/api/v1/admin/services/{service}/activate` | Reactivación |
| `POST` | `/api/v1/admin/services/{service}/deactivate` | Baja lógica |
| `GET` | `/api/v1/admin/barbers/{barber}/schedules` | Horario semanal |
| `PUT` | `/api/v1/admin/barbers/{barber}/schedules` | Reemplazo del horario semanal |
| `DELETE` | `/api/v1/admin/barbers/{barber}/schedules` | Vaciado del horario |
| `GET` | `/api/v1/admin/barbers/{barber}/time-blocks` | Bloqueos, con filtros `from`/`to` |
| `POST` | `/api/v1/admin/barbers/{barber}/time-blocks` | Alta de bloqueo |
| `DELETE` | `/api/v1/admin/barbers/{barber}/time-blocks/{block}` | Eliminación de bloqueo |

---

## 5. Verificación ejecutada

### Backend

```text
composer quality
  pint --test                       → passed
  phpstan analyse (nivel 8)         → passed, errors: 0
  composer audit --locked           → sin avisos de seguridad
  php artisan test --compact        → 95 pruebas / 432 aserciones, todas en verde
```

### Migraciones y seed

Docker no estaba disponible en la máquina (`dockerDesktopLinuxEngine` no responde), así que la validación se hizo
con PHP 8.4 local y una base **SQLite** temporal:

```text
php artisan migrate:fresh --seed --force
  → migraciones de tenants, users, services, barber_schedules, time_blocks, cache, jobs,
    audit_logs y personal_access_tokens
  → DatabaseSeeder crea demo.fadespace.test, administrador, 3 barberos, 4 servicios y 36 franjas

php artisan db:seed --force          (segunda ejecución)
  → sin duplicados: tenants 1, users 4, services 4, schedules 36
```

La prueba `DatabaseSeederTest` automatiza la comprobación de idempotencia.

### Calidad de código

- Pint corrigió únicamente el orden de importaciones en `bootstrap/providers.php`.
- PHPStan nivel 8 quedó sin errores tras tipar los nuevos puertos, *requests* y recursos.
- No se modificó la suite de arquitectura; las nuevas clases respetan las dependencias permitidas.

---

## 6. Hallazgos y ajustes relevantes

1. **Invalidación de la caché de dominio.** Actualizar `tenants.settings` no basta con invalidar el catálogo:
   `ResolveTenant` guarda el `TenantRecord` completo en `tenant:domain:{domain}`. Se añadió la invalidación explícita
   en `EloquentTenantStore::updateSettings()` y una prueba que lo verifica.
2. **Horarios con varias franjas por día.** El modelo inicial de una sola franja por día no cubre el receso de
   almuerzo. Se adoptó una lista de `ScheduleWindow` por día, con validación de traslapes y límite de 50 franjas por
   reemplazo.
3. **Bloqueos en UTC.** Las fechas se convierten a UTC al persistir y se devuelven en UTC, independientemente de la
   zona horaria del cliente; la conversión a hora local queda para la capa de presentación.
4. **Marca parcial.** `brand` se mezcla campo a campo con la configuración existente, de modo que un `PATCH` que solo
   envía `primary_color` no borra los otros colores.
5. **Seeder sin `WithoutModelEvents`.** El *hook* `creating` de `BelongsToTenant` debe seguir activo para asignar
   `tenant_id`; el contexto se fija explícitamente y se libera al final.
6. **Avisos de seguridad de Symfony.** `composer audit` reportó cinco avisos en `symfony/http-kernel`,
   `symfony/mailer` y `symfony/routing` (ramas 8.1.x). Se actualizaron a 8.1.12/8.1.13 junto con los componentes
   asociados; la auditoría queda sin avisos y la suite sigue en verde.

---

## 7. Límites y pendientes explícitos

| Elemento | Estado | Dónde se cierra |
|---|---|---|
| UI de servicios, configuración y horarios (Livewire) | Fuera de E-03; la API está lista | T-151 |
| Validación de bloqueos contra citas existentes | Solo se validan traslapes entre bloqueos | T-132/T-140 |
| Uso del horario y la configuración en disponibilidad | Persistencia y validación listas | T-132 |
| Agenda por silla y edición visual de horarios | Fuera de E-03 | T-152 |
| Validación sobre MySQL/Docker | Motor Docker no disponible; se usó SQLite | Repetir `migrate:fresh --seed` en `compose.yaml` |
| `EXPLAIN` de los índices nuevos | Índices creados y cubiertos por pruebas funcionales | T-130/T-133 |

---

## 8. Inventario de archivos principales

```text
backend/
  app/Domain/Catalog/{ScheduleWindow,TimeBlockReason,Exceptions/*}
  app/Domain/Tenancy/{BusinessDay,BusinessHours,BrandColors,TenantSettings}
  app/Application/Catalog/{ManageService,ManageSchedule,ManageTimeBlock,*Input,*Draft,*Record,Ports/*}
  app/Application/Tenancy/UpdateTenantSettings.php
  app/Infrastructure/Catalog/{CatalogCache,CatalogServiceProvider,EloquentServiceStore,EloquentScheduleStore,EloquentTimeBlockStore}
  app/Infrastructure/Tenancy/{EloquentTenantStore,ResolveTenant}
  app/Infrastructure/Persistence/Eloquent/Models/{Service,BarberSchedule,TimeBlock}
  app/Http/Controllers/Api/V1/Admin/{ServiceController,SettingsController,ScheduleController,TimeBlockController}
  app/Http/Requests/Api/V1/Admin/{StoreServiceRequest,UpdateServiceRequest,UpdateTenantSettingsRequest,UpdateScheduleRequest,StoreTimeBlockRequest,ListTimeBlocksRequest}
  app/Http/Resources/{ServiceResource,TenantSettingsResource,BarberScheduleResource,TimeBlockResource}
  app/Http/Policies/StaffPolicy.php
  database/migrations/2026_12_02_000001_create_services_table.php
  database/migrations/2026_12_02_000002_create_barber_schedules_table.php
  database/migrations/2026_12_02_000003_create_time_blocks_table.php
  database/seeders/DatabaseSeeder.php
  tests/Feature/Catalog/{ServicesTest,SettingsTest,SchedulesTest,TimeBlocksTest,DatabaseSeederTest}.php
  tests/Unit/Domain/Catalog/ScheduleWindowTest.php
  tests/Unit/Tenancy/TenantSettingsTest.php
  composer.json · composer.lock   (parches de seguridad de Symfony 8.1.12/8.1.13)
docs/
  01-spec.md · 03-tasks.md · 04-traceability.md · status/E-03-report.md
```

---

## 9. Control de cambios del informe

| Versión | Fecha | Cambio |
|---|---|---|
| 1.0 | 2026-12-02 | Informe inicial de cierre de E-03: T-120…T-123 completadas, endpoints, verificación local (95 pruebas / 432 aserciones), parches de seguridad de Symfony y límites explícitos. |
