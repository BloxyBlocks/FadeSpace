# ADR-011 — Dashboard administrativo con Livewire 4 y Alpine.js

- **Estado:** Aceptado (sujeto a ratificación)
- **Fecha:** 2026-12-15
- **Requisitos:** C-07, C-10, C-12, C-14, C-17, RF-04…RF-07, RF-17, RF-38, RF-39, RNF-08
- **Tareas:** T-150…T-154 (E-05), T-108, T-111, T-120…T-122, T-140, T-143, T-146

## Contexto

E-05 necesita un panel administrativo navegable para el personal de la barbería con:

- inicio de sesión web (ADR-002: sesión de Laravel, guard `web`, rol administrador);
- CRUD de barberos, servicios, horarios y configuración del tenant sin duplicar las reglas de
  `ManageBarber`, `ManageService`, `ManageSchedule` y `UpdateTenantSettings`;
- agenda diaria por silla con creación, movimiento y cancelación manual de citas, reutilizando
  `ConfirmAppointment`, `RescheduleAppointment` y `CancelAppointment`;
- KPIs del día (citas, ocupación por silla, cancelaciones y no-shows) y una vista de auditoría filtrable
  solo para administradores.

El proyecto ya sirve el embudo público como Blade + Alpine (ADR-005), usa Laravel 13/PHP 8.4 y exige
Clean Architecture, Larastan 8 y Pest. La disyuntiva es cómo construir la capa interactiva del panel sin
introducir un segundo backend ni una SPA separada.

## Decisión

Se adopta **Livewire 4 (`livewire/livewire ^4.4`) con Blade y Alpine.js** para todo el dashboard:

1. **Una sola aplicación Laravel.** Las vistas son rutas web que renderizan componentes Livewire de página
   completa (`#[Layout('components.layouts.app')]`). No hay API interna ni build de JavaScript propio del
   panel: el bundle de Livewire se sirve con `@livewireScripts` y Alpine viene incluido.
2. **Autorización en el borde HTTP.** Las rutas viven bajo `tenant`, `tenant.active` y, salvo `/login`,
   `auth` + `dashboard.admin`. El tenant siempre se resuelve por `Host`; la UI nunca acepta `tenant_id`.
3. **Reglas en los casos de uso existentes.** Los componentes solo orquestan estado de formulario y
   llaman a `ManageBarber`, `ManageService`, `ManageSchedule`, `UpdateTenantSettings`,
   `ConfirmAppointment`, `RescheduleAppointment`, `CancelAppointment` y `GetAuditTrail`. Las excepciones
   de dominio se muestran con su mensaje; no se reimplementan validaciones de negocio en la vista.
4. **Cálculos puros.** Los KPIs se calculan en `Domain/Scheduling/DailyMetricsCalculator`; la agenda y
   los nombres se ensamblan en `Application/Dashboard`. Las vistas solo formatean y pintan.
5. **Rutas de actualización protegidas.** `Livewire::setUpdateRoute` se registra con los mismos
   middleware (`web`, `tenant`, `tenant.active`, `auth`, `dashboard.admin`) y
   `addPersistentMiddleware([...])`, de modo que una actualización AJAX no pueda saltarse el tenant ni el
   rol.
6. **Estilo sin dependencia extra.** Tailwind CSS 4 (ya presente para la página pública) cubre el diseño;
   no se añade un framework de componentes ni un paquete de administración.

## Alternativas descartadas

| Alternativa | Por qué no |
|---|---|
| SPA con React/Vue o Inertia | Añade un segundo cliente, build y estado de autenticación para un panel interno; duplica el contrato con Laravel y complica la sesión web del ADR-002. |
| Filament u otro panel prefabricado | Impone su modelo de recursos, permisos y rutas; el tenant se resuelve por dominio y las reglas ya viven en casos de uso propios. Añadiría una dependencia grande sin necesidad. |
| Blade + `fetch` contra una API interna | Obliga a mantener endpoints adicionales, manejo manual de CSRF/errores y estados de carga; Livewire ya resuelve esos casos sobre las mismas rutas web. |
| Controladores + formularios Blade clásicos | Cada acción exige una ruta y una recarga completa; la agenda y los filtros de auditoría pierden la interacción inmediata sin ganar simplicidad. |

## Consecuencias

**Positivas**

- El panel comparte dominio, validaciones, auditoría y transacciones con la API; no hay una segunda
  implementación de las reglas.
- Menos superficie: sin SPA, sin API interna, sin autenticación duplicada.
- Las pruebas usan `Livewire::test()` sobre los componentes reales y `actingAs()` para la sesión; los
  casos de uso siguen cubiertos por sus suites.
- El layout es responsive (menú lateral colapsable en móvil) y cumple el enfoque mobile-first del panel.

**Negativas y mitigaciones**

- Livewire añade una dependencia de servidor y tráfico AJAX con estado → se fija `^4.4`, se protege la
  ruta de actualización con los mismos middleware y se documenta en este ADR (C-17).
- El estado del formulario vive en propiedades públicas del componente → las propiedades se validan en
  cada acción y los casos de uso vuelven a validar; ninguna propiedad se usa como autoridad de negocio.
- Los componentes de página requieren el layout correcto → el layout `components.layouts.app` resuelve
  tenant, usuario y navegación; el layout `guest` cubre el login.

## Trazabilidad

| Artefacto | Ubicación |
|---|---|
| Componentes de página | `app/Livewire/Admin/{Dashboard,Agenda,Barbers,Services,Schedules,Settings,Audit}.php` |
| Autenticación | `app/Livewire/Auth/Login.php`, `app/Http/Controllers/Dashboard/LogoutController.php`, `app/Http/Middleware/EnsureDashboardAdmin.php` |
| Rutas | `routes/web.php` |
| Layouts y vistas | `resources/views/components/layouts/{app,guest}.blade.php`, `resources/views/livewire/**` |
| Casos de uso reutilizados | `Application/Catalog/*`, `Application/Identity/ManageBarber`, `Application/Booking/*`, `Application/Tenancy/UpdateTenantSettings`, `Application/Audit/GetAuditTrail` |
| KPIs | `Domain/Scheduling/DailyMetricsCalculator`, `Application/Dashboard/GetDailyMetrics` |
| Pruebas | `tests/Feature/Admin/{DashboardAuthTest,DashboardTest,AgendaTest,CatalogAdminTest,AuditTrailTest}.php`, `tests/Unit/Domain/Scheduling/DailyMetricsCalculatorTest.php` |

## Registro

| Versión | Fecha | Cambio |
|---|---|---|
| 1.0 | 2026-12-15 | ADR inicial: Livewire 4 + Alpine para el dashboard de E-05, sesión web del ADR-002, reutilización de casos de uso y ruta de actualización protegida por tenant y rol. |
