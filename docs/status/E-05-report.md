# Informe de cierre — E-05 «Dashboard administrativo»

**Épica:** E-05 · **Fase:** F1 — MVP Core
**Fecha de cierre:** 2026-12-15
**Autor:** Diego Alejandro Zamora Gallego
**Alcance:** T-150 … T-154 de `docs/03-tasks.md`
**Estado:** E-05 cerrada con pruebas automatizadas; la verificación visual en dispositivos reales queda en T-343

---

## 1. Resumen ejecutivo

| Estado | Tareas |
|---|---|
| Completadas y verificadas | **5** — T-150…T-154 |
| Con evidencia parcial | 0 |

E-05 entrega el panel administrativo del tenant sobre la base de E-02/E-03/E-04:

- inicio de sesión web con la sesión del ADR-002, sesión persistente, cierre de sesión y bloqueo de barberos;
- layout responsive con navegación lateral, menú colapsable en móvil y nombre de la barbería resuelto por `Host`;
- CRUD de barberos, servicios, horarios y configuración del tenant reutilizando los casos de uso ya probados;
- agenda diaria por silla con creación manual, movimiento y cancelación de citas, y errores de dominio visibles;
- KPIs del día (citas por estado, ocupación por silla, cancelaciones y no-show) calculados en dominio puro;
- vista de auditoría filtrable por acción, entidad y rango de fechas, con actor, IP y *diff* antes/después.

**Verificación ejecutada:** `composer quality` en verde con Pint limpio, PHPStan nivel 8 sin errores,
`composer audit --locked` sin avisos y Pest **204 pruebas / 1035 aserciones**. La base de partida al cerrar E-04
era **167 pruebas / 882 aserciones**; E-05 añade **37 pruebas y 153 aserciones**.

**Dependencia nueva:** `livewire/livewire ^4.4` (instalada 4.4.13), justificada en **ADR-011** (C-17).

---

## 2. Detalle por tarea

### T-150 — Layout Livewire/Alpine, autenticación web y navegación ✅

- `Livewire/Auth/Login` valida teléfono E.164 y contraseña contra el guard `web`, rechaza barberos y cuentas
  inactivas, regenera la sesión y redirige a `/dashboard`. Los errores no distinguen “teléfono inexistente” de
  “contraseña incorrecta”.
- `EnsureDashboardAdmin` (alias `dashboard.admin`) exige `role = admin` y `is_active`; un barbero autenticado recibe
  `403`.
- `LogoutController` invalida la sesión y el token CSRF.
- `routes/web.php` agrupa todo bajo `tenant` + `tenant.active`; `/login` es público del tenant y el resto exige
  `auth` + `dashboard.admin`.
- Layouts `components.layouts.app` (panel) y `components.layouts.guest` (acceso) con Tailwind 4, menú lateral
  colapsable (Alpine) y enlaces a todas las secciones.
- `Livewire::setUpdateRoute` se registra en `AppServiceProvider` con `web`, `tenant`, `tenant.active` y
  `addPersistentMiddleware([ResolveTenant, EnsureTenantActive, Authenticate, EnsureDashboardAdmin])`, de modo que
  una actualización AJAX no puede eludir tenant ni rol.

### T-151 — Vistas de barberos, servicios, horarios y configuración ✅

- `Livewire/Admin/Barbers`: alta con teléfono normalizado a E.164, contraseña mínima de 12 caracteres, tipo y valor
  de comisión; edición de nombre, correo y comisión; activación/desactivación con confirmación. Delega en
  `ManageBarber` y muestra `DomainException` sin capturar reglas por su cuenta.
- `Livewire/Admin/Services`: alta/edición de nombre, precio, duración y *buffer*; activación/desactivación con
  confirmación. Delega en `ManageService`.
- `Livewire/Admin/Schedules`: selección de barbero, lista editable de franjas semanales, alta/baja de franjas,
  guardado transaccional y vaciado del horario. Delega en `ManageSchedule`, que conserva las validaciones de
  horario de atención y traslapes.
- `Livewire/Admin/Settings`: zona horaria, moneda, idioma, cuadrícula, antelaciones, ventana de cancelación, gracia,
  métodos de pago, horario de atención de los siete días y colores de marca. Delega en `UpdateTenantSettings` y
  vuelve a cargar el `TenantSettings` validado.

### T-152 — Agenda por silla con creación, movimiento y cancelación ✅

- `Livewire/Admin/Agenda` carga el día en la zona horaria del tenant y agrupa las citas por barbero (silla activa o
  inactiva).
- **Crear:** formulario con nombre/teléfono del cliente, barbero, inicio local y servicios; resuelve/crea el cliente
  y llama a `ConfirmAppointment` con origen `admin`, por lo que hereda *lock* por barbero, revalidación de
  disponibilidad, *snapshot*, auditoría y evento. Un traslape muestra `SLOT_TAKEN`.
- **Mover:** `RescheduleAppointment` con `customerId = null`; conserva los servicios y valida la nueva franja.
- **Cancelar:** `CancelAppointment` con `CancelledBy::Admin`, confirmación visual (`wire:confirm`) y auditoría
  `appointment.cancelled`.
- La vista muestra hora local, estado, referencia, cliente, teléfono, servicios y total; las sillas sin horario
  aparecen como inactivas.

### T-153 — KPIs del día ✅

- `Domain/Scheduling/AppointmentMetric`, `ChairOccupancy` y `DailyMetrics` son objetos puros; `DailyMetricsCalculator`
  cuenta estados y minutos sin depender de Eloquent.
- La ocupación suma solo citas que consumen la silla (`pending`, `confirmed`, `in_chair`, `completed`); canceladas y
  no-show se informan por separado. Una capacidad cero produce `0 %` y nunca divide entre cero.
- `Application/Dashboard/GetDailyMetrics` arma el día: barberos activos, capacidad según franjas del *weekday*,
  citas del día y nombres de silla. `Dashboard` expone KPIs por fecha y la tabla de ocupación por silla.

### T-154 — Auditoría filtrable ✅

- Puerto `Application/Audit/Ports/AuditLogReader` + `Infrastructure/Observability/EloquentAuditLogReader`; el
  `tenant_id` es el primer filtro de toda consulta y el nombre del actor se resuelve con `LEFT JOIN` acotado al
  tenant.
- Filtros por acción, entidad y rango de fechas inclusivo; paginación de 25 eventos y lista de acciones disponibles.
- `Livewire/Admin/Audit` reinicia la página al cambiar filtros, corrige páginas fuera de rango y muestra actor, IP y
  *diff* antes/después. Solo accesible para administradores.

---

## 3. Arquitectura y decisiones aplicadas

- **Clean Architecture:** los componentes Livewire no contienen reglas de negocio; orquestan estado y delegan en
  `Application/*`. Los KPIs viven en `Domain/*` y la lectura de auditoría pasa por un puerto.
- **Multi-tenant *fail-closed*:** el tenant se resuelve por `Host`; la UI nunca recibe `tenant_id`. El *scope* global
  sigue protegiendo cada consulta y la vista de auditoría lo aplica explícitamente.
- **Autenticación:** sesión de Laravel del ADR-002 para el panel; no se reutiliza Sanctum de personal ni se crea una
  API interna.
- **Ruta de actualización Livewire:** protegida con los mismos middleware que las páginas y con *middleware*
  persistentes, para que cada actualización vuelva a resolver tenant y rol.
- **Errores de dominio:** el manejador web renderiza `errors.domain` para excepciones de dominio, salvo peticiones
  `X-Livewire`, que conservan su respuesta JSON y el mensaje en el componente.
- **Auditoría:** se reutiliza `audit_logs`; la vista es de solo lectura y no crea eventos propios.
- **Pruebas:** `Livewire::test()` + `actingAs()`; `tests/Pest.php` carga también el `TenantRecord` necesario para
  layouts y configuración. `tests/TestCase.php` conserva el usuario de `actingAs` tras `forgetGuards()` en cada
  petición, porque la suite limpia guards entre llamadas.

---

## 4. Rutas añadidas

| Método | Ruta | Propósito |
|---|---|---|
| `GET` | `/login` | Inicio de sesión del personal administrativo |
| `POST` | `/logout` | Cierre de sesión |
| `GET` | `/` | Redirección a `/dashboard` |
| `GET` | `/dashboard` | KPIs del día y ocupación por silla |
| `GET` | `/agenda` | Agenda diaria por silla |
| `GET` | `/barberos` | CRUD de barberos |
| `GET` | `/servicios` | CRUD de servicios |
| `GET` | `/horarios` | Franjas semanales por barbero |
| `GET` | `/configuracion` | Configuración del tenant |
| `GET` | `/auditoria` | Auditoría filtrable (solo administrador) |

Todas las rutas resuelven el tenant por `Host`; las que no son `/login` exigen sesión y rol administrador.

---

## 5. Verificación ejecutada

```text
composer quality
  pint --test                       → passed
  phpstan analyse (nivel 8)         → passed, errors: 0
  composer audit --locked           → sin avisos de seguridad
  php artisan test --compact        → 204 pruebas / 1035 aserciones, todas en verde
```

Suites nuevas o ampliadas:

```text
tests/Unit/Domain/Scheduling/DailyMetricsCalculatorTest.php   4
tests/Feature/Admin/DashboardAuthTest.php                    14
tests/Feature/Admin/DashboardTest.php                         2
tests/Feature/Admin/AgendaTest.php                            5
tests/Feature/Admin/CatalogAdminTest.php                      8
tests/Feature/Admin/AuditTrailTest.php                        4
```

La suite completa mantiene en verde arquitectura, aislamiento multi-tenant, autenticación de personal, catálogo,
horarios, bloqueos, reserva Zero-Login y *seed*.

### Dependencias y seguridad

`composer audit` detectó avisos en la línea base; se actualizaron `laravel/framework` a **13.47.0**,
`guzzlehttp/guzzle` a **8.8.0**, `webmozart/assert` a **2.6.0** y `predis/predis` a **≥ 3.8.1**. La auditoría quedó
sin avisos y la suite siguió en verde (167 / 886 tras el parche, antes de las pruebas nuevas).

---

## 6. Hallazgos y ajustes relevantes

1. **Guards en pruebas HTTP.** La suite limpia los guards entre peticiones; `actingAs()` se perdía y las rutas
   devolvían `302` al login. `tests/TestCase.php` recuerda el usuario y lo reaplica tras `forgetGuards()`.
2. **Tenant en pruebas Livewire.** `TenantContext` solo recibía el `TenantId`; los layouts y la configuración
   necesitan el `TenantRecord`. `setTenantContext()` ahora lo carga con `TenantStore`.
3. **Fechas en SQLite.** `scheduled_date` se persiste como `Y-m-d 00:00:00`; las aserciones de base de datos se
   ajustaron a ese formato sin cambiar el contrato de dominio.
4. **Ocupación.** Las citas canceladas y los no-show no consumen capacidad; el KPI los informa aparte. Se corrigió
   la expectativa del caso con capacidad cero y un cálculo agregado de `10 %` en la prueba.
5. **`planGate` en pruebas de barberos.** El alta de un barbero fallaba por usar el mismo teléfono del administrador;
   el caso de prueba se ajustó para ejercer el alta real sin colisión de identidad.
6. **Livewire y sesión.** `request()->session()` no existe en el contexto de prueba del componente; se usa
   `session()->regenerate()` dentro del login.
7. **Ruta de actualización.** Sin los *middleware* persistentes, una actualización AJAX podía quedarse sin tenant.
   Se registran explícitamente en `AppServiceProvider`.

---

## 7. Límites y pendientes explícitos

| Elemento | Estado | Dónde se cierra |
|---|---|---|
| Checklist visual a 360 px y dispositivos reales | Layout responsive implementado | T-343 |
| Agenda en tiempo real | La vista se refresca por acción; sin *broadcast* | E-08 (Reverb) |
| Reordenar citas de la agenda tras la reserva pública | La agenda y la API comparten dominio | E-06 |
| `EXPLAIN` formal de las consultas de KPIs/auditoría | Índices existentes y consultas acotadas | T-171/T-207 |
| Retención y purga de `audit_logs` | Registro completo; sin política de retención | F3 (privacidad) |
| Acciones de no-show y Modo Silla desde el panel | API y comando listos | T-249 (app del barbero) |

---

## 8. Inventario de archivos principales

```text
backend/
  app/Domain/Scheduling/{AppointmentMetric,ChairOccupancy,DailyMetrics,DailyMetricsCalculator}.php
  app/Application/Dashboard/{DashboardMetrics,GetDailyMetrics,AgendaChair,DailyAgenda,GetDailyAgenda}.php
  app/Application/Audit/{AuditLogFilter,AuditLogEntry,AuditLogPage,GetAuditTrail,Ports/AuditLogReader}.php
  app/Application/Identity/AuthenticateDashboardStaff.php
  app/Infrastructure/Observability/EloquentAuditLogReader.php
  app/Livewire/Concerns/InteractsWithDashboard.php
  app/Livewire/Auth/Login.php
  app/Livewire/Admin/{Dashboard,Agenda,Barbers,Services,Schedules,Settings,Audit}.php
  app/Http/Controllers/Dashboard/LogoutController.php
  app/Http/Middleware/EnsureDashboardAdmin.php
  resources/views/components/layouts/{app,guest}.blade.php
  resources/views/components/status-badge.blade.php
  resources/views/errors/domain.blade.php
  resources/views/livewire/auth/login.blade.php
  resources/views/livewire/admin/*.blade.php
  routes/web.php · app/Providers/AppServiceProvider.php · bootstrap/app.php
  tests/Feature/Admin/*.php
  tests/Unit/Domain/Scheduling/DailyMetricsCalculatorTest.php
  tests/TestCase.php · tests/Pest.php
  composer.json · composer.lock   (Livewire 4.4.13, Laravel 13.47.0)
docs/
  01-spec.md (§8.10, CC-06) · 03-tasks.md · 04-traceability.md
  adr/ADR-011-livewire-dashboard.md · adr/README.md
  status/E-05-report.md · README.md
```

---

## 9. Control de cambios del informe

| Versión | Fecha | Cambio |
|---|---|---|
| 1.0 | 2026-12-15 | Informe inicial de cierre de E-05: T-150…T-154 completadas, rutas del panel, ADR-011, CC-06, verificación local (204 pruebas / 1035 aserciones) y límites explícitos. |
