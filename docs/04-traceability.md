# Matriz de trazabilidad — FadeSpace

**Versión:** 1.7  
**Estado:** F0 cerrada en G2 (2026-11-17) · infraestructura validada en entorno real (T-100) · **E-02 cerrada (2026-11-23)** · **E-03 cerrada (2026-12-02)** · **E-04 cerrada (2026-12-04)** · **E-05 cerrada (2026-12-15)** · F1 en curso  
**Autor:** Diego Alejandro Zamora Gallego  
**Regla:** ningún requisito se cierra en G4 sin módulo, tarea y prueba asociados (C-02).

**Cómo leer esta matriz:**

- *Módulo* usa rutas relativas a `backend/app/` (Laravel) o `mobile/` (Flutter).
- *Prueba* indica el archivo o suite que verifica el requisito (`tests/…` en Laravel; `test/…` en Flutter).
- *Estado* se actualiza al completar la tarea: `Pendiente` → `En curso` → `Completado (Fx)`.

---

## 1. Constitución → mecanismo de cumplimiento

| Regla | Principio | Mecanismo de verificación | Tareas | Estado |
|---|---|---|---|---|
| C-01 | La especificación manda | Control de cambios (constitución §14), revisión en G1–G4 | T-007, T-346 | En curso |
| C-02 | Trazabilidad total | Este documento actualizado en cada tarea; revisión en G4 | T-004, T-346 | En curso |
| C-03 | Aislamiento multi-tenant | `TenantScope`, `TenantCache`, canales autorizados; suite de fuga en CI | T-102, T-103, T-104, T-105, T-110, T-202 | Cumple (F1, E-02; suite de aislamiento en CI) |
| C-04 | Integridad transaccional e idempotencia | `DB::transaction`, `Idempotency-Key`, `afterCommit`; pruebas de integración | T-140, T-203, T-212, T-224 | Cumple en F1 (confirmación idempotente, eventos `afterCommit` y prueba 50-way secuencial; cobros en F2) |
| C-05 | Cero overbooking | *Hold* (Lua) + `FOR UPDATE`; prueba de concurrencia | T-135, T-136, T-140, T-141 | Cumple en local (F1: *hold* atómico/fallback, revalidación y 50-way sobre SQLite; MySQL/Docker pendiente) |
| C-06 | Dinero exacto e inmutable | `Money` (`bcmath`), tabla de solo inserción, reversos; pruebas de propiedades | T-131, T-210, T-211, T-212, T-213 | Pendiente |
| C-07 | Clean Architecture | Pruebas de arquitectura en CI | T-006 | Completado (F0) |
| C-08 | Estándares de código | Pint (PSR-12), Larastan nivel 8, `flutter analyze` en CI | T-005, T-011, T-012, T-100 | Cumple (CI remoto verde y protección de `main` aplicada) |
| C-09 | Tiempo real < 200 ms | Métrica `emitted_at`, monitor sintético y carga WS | T-008, T-203, T-206, T-207 | En curso (F0: p95 18,8 ms en local; carga real pendiente) |
| C-10 | Mobile-first y ergonomía | Tema de Modo Silla, *golden tests*, checklist 360 px | T-012, T-220, T-223, T-225, T-343 | Pendiente |
| C-11 | Zero-Login seguro | OTP con *hash*, límites de tasa, token de alcance limitado | T-137, T-138 | Cumple en F1 (OTP hasheado, 3/h por teléfono y 10/h por IP, token `customer:booking` de 30 días) |
| C-12 | Seguridad y privacidad | Autenticación, consentimiento, anonimización, revisión OWASP | T-108, T-139, T-312, T-341, T-342 | En curso (F1: autenticación de personal con Sanctum; OWASP y anonimización en T-341/T-342) |
| C-13 | Rendimiento y recursos | Índices, caché Redis, `preventLazyLoading`, presupuesto de la página de reserva | T-105, T-120, T-130, T-133, T-164 | En curso (F1: caché de catálogo `t:{tid}:catalog`; índices de agenda y consultas en lote en T-130/T-133; presupuesto web en T-164) |
| C-14 | Observabilidad y auditoría | `RequestContext`, logs JSON, `audit_logs` | T-014, T-146, T-154 | Completado (F0, base; E-04 audita confirmación, cancelación, reprogramación, no-show y expiración; E-05 expone la vista filtrable) |
| C-15 | Calidad verificable | CI obligatorio; DoD por tarea; suites críticas (aislamiento, concurrencia, dinero) | T-011, T-100, T-110, T-141 | Cumple en F0/F1 (checks obligatorios en `main`; aislamiento en E-02; concurrencia 50-way secuencial en E-04; dinero en F2) |
| C-16 | Puertas de aprobación | Revisión humana en G1-G4 y *release gates* | T-007, T-172, T-251, T-346 | En curso (G1/G2 aprobadas 2026-11-17; G3/G4 pendientes) |
| C-17 | Simplicidad sostenible | ADR por dependencia; backlog separado | T-013, T-345 | Completado (F0; ADR-001…007, 010 y 011) |
| C-18 | Tiempo y zona horaria | `Clock`, UTC en almacenamiento, `scheduled_date` local | T-131, T-130 | Cumple en F1 (puerto `Clock`, rangos UTC y `scheduled_date` en la zona del tenant) |

---

## 2. Requisitos funcionales

### Tenancy e identidad

| Req. | Módulo principal | Tarea | Prueba / verificación | Fase | Estado |
|---|---|---|---|---|---|
| RF-01 | `Application/Tenancy/ProvisionTenant`, `Console/Commands/CreateTenantCommand` | T-101, T-106, T-333 | `tests/Feature/Tenancy/ProvisionTenantTest` | F1 (autoservicio F3) | Completado (F1 — E-02) |
| RF-02 | `Infrastructure/Tenancy/ResolveTenant`, `Infrastructure/Persistence/Eloquent/Concerns/BelongsToTenant` | T-102, T-103, T-104, T-105 | `tests/Integration/Tenancy/TenantIsolationTest`, `tests/Feature/Tenancy/ResolveTenantTest` | F1 | Completado (F1 — E-02) |
| RF-03 | `Application/Identity/AuthenticateStaff`, `Http/Controllers/Api/V1/Staff/AuthController`, `Http/Policies/StaffPolicy` | T-108, T-109 | `tests/Feature/Auth/StaffAuthTest`, `tests/Feature/Auth/RolePermissionsTest` | F1 | Completado (F1 — E-02) |
| RF-04 | `Application/Identity/ManageBarber`, `Http/Controllers/Api/V1/Admin/BarberController`, `Livewire/Admin/Barbers` | T-111, T-151 | `tests/Feature/Admin/BarbersTest`, `tests/Feature/Admin/CatalogAdminTest`, `tests/Unit/Tenancy/PlanGateTest` | F1 | Completado (F1 — API y UI) |
| RF-05 | `Application/Catalog/ManageService`, `Infrastructure/Catalog/CatalogCache`, `Http/Controllers/Api/V1/Admin/ServiceController`, `Livewire/Admin/Services` | T-120, T-151 | `tests/Feature/Catalog/ServicesTest`, `tests/Feature/Admin/CatalogAdminTest` | F1 | Completado (F1 — API y UI) |
| RF-06 | `Domain/Tenancy/TenantSettings`, `Application/Tenancy/UpdateTenantSettings`, `Http/Controllers/Api/V1/Admin/SettingsController`, `Livewire/Admin/Settings` | T-121, T-151 | `tests/Feature/Catalog/SettingsTest`, `tests/Unit/Tenancy/TenantSettingsTest`, `tests/Feature/Admin/CatalogAdminTest` | F1 | Completado (F1 — API y UI) |
| RF-07 | `Application/Catalog/ManageSchedule`, `Application/Catalog/ManageTimeBlock`, `Http/Controllers/Api/V1/Admin/{ScheduleController,TimeBlockController}`, `Livewire/Admin/Schedules` | T-122, T-151 | `tests/Feature/Catalog/SchedulesTest`, `tests/Feature/Catalog/TimeBlocksTest`, `tests/Feature/Admin/CatalogAdminTest` | F1 | Completado (F1 — API y UI) |

### Reserva Zero-Login

| Req. | Módulo principal | Tarea | Prueba / verificación | Fase | Estado |
|---|---|---|---|---|---|
| RF-08 | `Domain/Scheduling/{SlotGrid,AvailabilityCalculator}`, `Application/Booking/GetAvailability`, `Http/Controllers/Api/V1/Public/AvailabilityController` (UI en T-161) | T-132, T-133, T-161 | `tests/Unit/Domain/Scheduling/{SlotGridTest,AvailabilityCalculatorTest}`, `tests/Feature/Booking/AvailabilityTest` | F1 | Completado (F1 — API; UI en T-161) |
| RF-09 | `Infrastructure/Booking/{RedisSlotHoldStore,CacheSlotHoldStore}`, `Application/Booking/CreateSlotHold`, `Http/Controllers/Api/V1/Public/HoldController` (UI en T-161) | T-135, T-136 | `tests/Feature/Booking/SlotHoldTest` | F1 | Completado (F1 — API; UI en T-161) |
| RF-10 | `Infrastructure/Booking/{RedisOtpStore,LogOtpChannel,SmsOtpChannel}`, `Application/Booking/RequestOtp`/`VerifyOtp`, `Http/Controllers/Api/V1/Public/OtpController` (UI en T-162) | T-137, T-138, T-162 | `tests/Feature/Booking/OtpTest` | F1 | Completado (F1 — API; UI en T-162) |
| RF-11 | `Application/Booking/ConfirmAppointment` + `ResolveBookableSlot`, `Http/Controllers/Api/V1/Public/AppointmentController` | T-140, T-141 | `tests/Feature/Booking/ZeroLoginBookingTest`, `tests/Integration/Booking/ConcurrentBookingTest` | F1 | Completado (F1 — 50-way secuencial en SQLite; MySQL/Docker pendiente) |
| RF-12 | `Domain/Scheduling/FirstAvailableSelector` | T-134 | `tests/Unit/Domain/Scheduling/FirstAvailableSelectorTest` | F1 | Completado (F1) |
| RF-13 | `Application/Booking/{CancelAppointment,RescheduleAppointment}`, `Http/Controllers/Api/V1/Public/CustomerAppointmentController` (UI en T-163) | T-143, T-163 | `tests/Feature/Booking/CustomerCancelTest` | F1 | Completado (F1 — API; UI en T-163) |
| RF-14 | `Application/Booking/CustomerResolver`, `Infrastructure/Booking/EloquentCustomerStore` | T-139 | `tests/Feature/Booking/OtpTest`, `tests/Feature/Booking/ZeroLoginBookingTest` | F1 | Completado (F1) |
| RF-15 | `Domain/Scheduling/{AppointmentStatus,AppointmentStateMachine}` | T-130, T-142 | `tests/Unit/Domain/Scheduling/AppointmentStateMachineTest` | F1 | Completado (F1) |
| RF-16 | `Application/Booking/{MarkNoShow,SuggestNoShowAppointments}`, `Http/Controllers/Api/V1/Admin/AppointmentController` (UI en T-249) | T-144, T-249 | `tests/Feature/Booking/StaffCancelNoShowTest` | F1 | Completado (F1 — API y comando; UI en T-249) |
| RF-17 | `Livewire/Admin/Agenda` | T-152 | `tests/Feature/Admin/AgendaTest` | F1 | Completado (F1 — UI) |

### App del barbero / Modo Silla

| Req. | Módulo principal | Tarea | Prueba / verificación | Fase | Estado |
|---|---|---|---|---|---|
| RF-18 | `Http/.../Barber/AgendaController`, `mobile/apps/barber_app/.../agenda` | T-222 | `tests/Feature/Barber/AgendaTest`, `test/features/agenda/agenda_controller_test.dart` | F2 | Pendiente |
| RF-19 | `Application/Chair/StartService`, `barber_app/.../chair_mode` | T-223 | `tests/Feature/Chair/StartServiceTest`, *golden test* del botón | F2 | Pendiente |
| RF-20 | `Application/Chair/CompleteAndCharge`, `barber_app/.../chair_mode` | T-224, T-225 | `tests/Feature/Chair/CompleteAndChargeTest` | F2 | Pendiente |
| RF-21 | `Application/Chair/QuickBlock` | T-226 | `tests/Feature/Chair/QuickBlockTest` | F2 | Pendiente |
| RF-22 | `Application/Chair/GetBarberDailyMetrics`, `barber_app/.../earnings` | T-227, T-324 | `tests/Feature/Barber/MetricsTest` | F2 | Pendiente |

### Fila virtual y walk-ins

| Req. | Módulo principal | Tarea | Prueba / verificación | Fase | Estado |
|---|---|---|---|---|---|
| RF-23 | `Domain/Queue/WalkInPlacer`, `Application/Queue/AddWalkIn`, `barber_app/.../walk_in`, `Livewire/Admin/Agenda` | T-240, T-241, T-246, T-247 | `tests/Unit/Domain/Queue/WalkInPlacerTest`, `tests/Feature/Queue/AddWalkInTest` | F2 | Pendiente |
| RF-24 | `Domain/Queue/WaitTimeEstimator`, `Application/Queue/RecalculateQueue` | T-240, T-242 | `tests/Unit/Domain/Queue/WaitTimeEstimatorTest`, `tests/Feature/Queue/RecalculateQueueTest` | F2 | Pendiente |
| RF-25 | `Livewire/Tv/QueueBoard`, `display_devices` | T-243, T-244, T-245 | `tests/Feature/Display/DisplayTokenTest`, `tests/Realtime/TvBoardTest` | F2 | Pendiente |
| RF-26 | `resources/views/queue/` | T-248 | `tests/Feature/Queue/QueueStatusTest` | F2 | Pendiente |

### Tiempo real

| Req. | Módulo principal | Tarea | Prueba / verificación | Fase | Estado |
|---|---|---|---|---|---|
| RF-27 | `Infrastructure/Realtime/*`, `routes/channels.php`, `fadespace_realtime` | T-201, T-202, T-203, T-204, T-206, T-207 | `tests/Realtime/BroadcastDeliveryTest`, `tests/Realtime/ChannelAuthorizationTest`, `tests/Load/ws-latency.js` | F2 | Pendiente |
| RF-28 | Endpoints de *snapshot*, `fadespace_realtime` (reconexión) | T-205, T-208, T-228 | `tests/Feature/Realtime/SnapshotTest`, `test/realtime/reconnect_test.dart` | F2 | Pendiente |

### Finanzas

| Req. | Módulo principal | Tarea | Prueba / verificación | Fase | Estado |
|---|---|---|---|---|---|
| RF-29 | `Domain/Billing/CommissionEngine`, `Domain/Billing/Strategies/*` | T-211 | `tests/Unit/Domain/Billing/CommissionEngineTest` (incluye propiedades) | F2 | Pendiente |
| RF-30 | `Application/Billing/RegisterTransaction`/`ReverseTransaction`, tabla `transactions` | T-210, T-212, T-213 | `tests/Feature/Billing/TransactionTest`, `tests/Feature/Billing/ReversalTest` | F2 | Pendiente |
| RF-31 | `Application/Billing/GetCashSummary`, `Livewire/Admin/Cash` | T-214, T-215 | `tests/Feature/Billing/CashSummaryTest` | F2 | Pendiente |
| RF-32 | `Domain/Billing/CashClosingCalculator`, `Application/Billing/CloseCashRegister`, `barber_app/.../earnings` | T-320, T-321, T-322, T-323, T-324 | `tests/Unit/Domain/Billing/CashClosingCalculatorTest`, `tests/Feature/Billing/CloseCashRegisterTest` | F3 | Pendiente |
| RF-33 | `Application/Billing/*Report*`, `Livewire/Admin/Reports` | T-325 | `tests/Feature/Billing/ReportsTest` | F3 | Pendiente |

### Automatización y monetización

| Req. | Módulo principal | Tarea | Prueba / verificación | Fase | Estado |
|---|---|---|---|---|---|
| RF-34 | `Domain/Rescue/*`, `Application/Rescue/*`, `gap_offers` | T-301, T-302, T-303, T-304, T-305, T-306, T-307 | `tests/Unit/Domain/Rescue/*Test`, `tests/Feature/Rescue/GapOfferTest` | F3 | Pendiente |
| RF-35 | `Infrastructure/Messaging/WhatsAppChannel`, `Application/Notifications/*`, `notification_logs` | T-310, T-311, T-312, T-313, T-314, T-315 | `tests/Feature/Notifications/WhatsAppTest`, `tests/Feature/Notifications/RemindersTest` | F3 | Pendiente |
| RF-36 | `Application/Subscriptions/*`, `Infrastructure/Payments/*`, `subscriptions` | T-330, T-331, T-332, T-333 | `tests/Feature/Subscriptions/SubscriptionLifecycleTest` | F3 | Pendiente |
| RF-37 | `Domain/Tenancy/PlanGate`, `Application/Subscriptions/EnforcePlanLimits` | T-330, T-332, T-334, T-315 | `tests/Unit/Domain/Tenancy/PlanGateTest`, `tests/Feature/Tenancy/PlanLimitsTest` | F3 | Pendiente |

### Transversales

| Req. | Módulo principal | Tarea | Prueba / verificación | Fase | Estado |
|---|---|---|---|---|---|
| RF-38 | `audit_logs`, `Listeners/WriteAuditLog`, `Livewire/Admin/Audit` | T-146, T-154 | `tests/Feature/Admin/AuditTrailTest` | F1 | Completado (F1 — UI filtrable) |
| RF-39 | `Livewire/Admin/{Dashboard,Agenda}`, `Application/Dashboard/*`, `Domain/Scheduling/DailyMetricsCalculator` | T-150, T-152, T-153 | `tests/Feature/Admin/{DashboardTest,AgendaTest,DashboardAuthTest}`, `tests/Unit/Domain/Scheduling/DailyMetricsCalculatorTest` | F1 | Completado (F1) |
| RF-40 | `resources/views/history/` | T-340 | `tests/Feature/Booking/HistoryTest` | F3 | Pendiente |
| RF-41 | `Application/Privacy/ExportCustomerData`/`AnonymizeCustomer` | T-341 | `tests/Feature/Privacy/AnonymizeCustomerTest` | F3 | Pendiente |

---

## 3. Requisitos no funcionales

| Req. | Módulo / mecanismo | Tarea | Prueba / verificación | Estado |
|---|---|---|---|---|
| RNF-01 | Reverb, `emitted_at`, monitor sintético | T-008, T-203, T-206, T-207, T-344 | `spikes/t008/latency-40.json` (p95 18,820 ms en local) + `tests/Load/ws-latency.js` (p95 < 200 ms) | En curso (F0; carga real pendiente) |
| RNF-02 | Consultas indexadas, `GetAvailability`, `ConfirmAppointment` | T-133, T-171, T-207 | k6: disponibilidad p95 < 300 ms; confirmación p95 < 600 ms | Pendiente |
| RNF-03 | `RedisSlotHoldStore` + `FOR UPDATE` | T-141 | `tests/Concurrency/ConcurrentBookingTest` | Pendiente |
| RNF-04 | `TenantScope`, `TenantCache`, `TenantAwareJob`, canales autorizados | T-110 | `tests/Integration/Tenancy/TenantIsolationTest` (HTTP, caché, colas y canales) | Cumple (F1 — E-02) |
| RNF-05 | Despliegue, monitoreo, alertas | T-170 | Monitor de disponibilidad en *staging*/producción | Pendiente |
| RNF-06 | Página de reserva Blade/Alpine con ≤ 250 KB en primera carga y TTI ≤ 3 s en 3G rápida (ADR-005); el cliente no usa Flutter | T-009, T-164, T-165 | `spikes/t009/` (2,32 MB descartan Flutter Web) + Lighthouse CI/WebPageTest sobre la página Blade + Playwright E2E | En curso (F1; presupuesto verificado en T-164) |
| RNF-07 | `barber_app/.../chair_mode`, `fadespace_ui` | T-220, T-223, T-225 | *Golden tests* + prueba manual con cronómetro | Pendiente |
| RNF-08 | Layouts responsive, apps Android 8+/iOS 15+ | T-012, T-150, T-229, T-343 | `tests/Feature/Admin/DashboardAuthTest` (rutas) + checklist 360 px y dispositivos reales | En curso (F1: layout del panel con menú colapsable; checklist en T-343) |
| RNF-09 | `fadespace_ui`, vistas Blade/Livewire | T-343 | Checklist WCAG 2.1 AA + pruebas de semántica | Pendiente |
| RNF-10 | Sanctum, `RateLimiter`, TLS/WSS | T-108, T-342 | `tests/Feature/Auth/*`, checklist OWASP ASVS | En curso (F1: login, token y *throttle* implementados; ASVS en T-342) |
| RNF-11 | Consentimiento, anonimización, minimización | T-139, T-341 | `tests/Feature/Privacy/*` + revisión documental | Pendiente |
| RNF-12 | `RequestContext`, logs JSON, métricas | T-014, T-206 | `tests/Feature/Observability/*` (formato JSON y enmascarado) + alertas configuradas | En curso (F0, base; métricas/alertas en F2) |
| RNF-13 | Pint, Larastan, `flutter analyze`, cobertura | T-005, T-011 | `composer quality` (Pint + PHPStan 8 + `composer audit` sin avisos + Pest 204/1035) y `melos exec … flutter test` en verde + pipeline de CI remoto | Cumple en F0/F1 (run 44215818457 verde; cobertura formal pendiente) |
| RNF-14 | Índices, `preventLazyLoading`, *eager loading* | T-005, T-120, T-122, T-130, T-133 | `preventLazyLoading` activo en `EloquentServiceProvider`; índices `(tenant_id, is_active)`, `(tenant_id, barber_id, weekday)`, `(tenant_id, barber_id, starts_at)` y los de agenda `(tenant_id, barber_id, scheduled_date, status)` / `(tenant_id, status, scheduled_start)`; consultas en lote y `EXPLAIN` en F1 | En curso (F0; índices de catálogo/horarios en E-03 y de agenda en E-04; `EXPLAIN` formal pendiente) |
| RNF-15 | Degradación segura sin Redis; sondeo | T-208, T-228, T-344 | `tests/Integration/Resilience/RedisDownTest` (ESC-25) | Pendiente |
| RNF-16 | l10n `es-CO`, `COP`, `America/Bogota` | T-012, T-106, T-121 | ARB `es`/`es_CO` + `flutter gen-l10n`; `TenantSettings` con valores por defecto en `tenant:create` y esquema completo en E-03 | En curso (F1: defaults en E-02 y configuración validada en E-03; l10n desde F0) |
| RNF-17 | Respaldos MySQL y restauración | T-170, T-345 | Simulacro de restauración documentado | Pendiente |
| RNF-18 | Aplicación *stateless*, Reverb con Redis | T-010, T-100, T-201 | `compose.yaml` (6 servicios, *healthchecks*) + prueba con 2 nodos | Cumple en local (T-100: stack, *seed* y Reverb validados; escalado en T-201) |
| RNF-19 | `X-Client-Version`, `/api/v1`, OpenAPI | T-221, T-345 | `tests/Feature/Api/ClientVersionTest` + contrato OpenAPI | Pendiente |
| RNF-20 | Migraciones expandir → contraer | T-011, T-345 | Workflow de CI definido; revisión en CI y *runbook* de despliegue | En curso (F0; migraciones en F1) |

---

## 4. Reglas de negocio

| Regla | Descripción corta | Requisito(s) | Tarea(s) | Escenario |
|---|---|---|---|---|
| RN-01 | `tenant_id` y *scope* en toda consulta | RF-02 | T-102 | ESC-07 |
| RN-02 | Dominio único y válido | RF-01 | T-101 | — |
| RN-03 | Teléfonos en E.164, únicos por tenant | RF-04, RF-14 | T-107, T-131 | — |
| RN-04 | UTC + `scheduled_date` local | RF-08, RF-15 | T-130, T-131 | — |
| RN-05 | Baja lógica con historial | RF-04, RF-05 | T-111, T-120 | — |
| RN-06 | *Snapshot* de precio y duración | RF-05, RF-11 | T-130, T-140 | ESC-01 |
| RN-07 | Cuadrícula de franjas configurable | RF-06, RF-08 | T-121, T-132 | — |
| RN-08 | Duración ocupada = Σ duración + mayor *buffer* | RF-08 | T-132 | — |
| RN-09 | Sin traslapes de citas ni bloqueos | RF-07, RF-11 | T-122, T-132, T-140 | ESC-04 |
| RN-10 | Horario y antelación mínima/máxima | RF-06, RF-08 | T-121, T-132 | — |
| RN-11 | Un *hold* por sesión, TTL 180 s | RF-09 | T-135, T-136 | ESC-02, ESC-03 |
| RN-12 | El *hold* no es una cita | RF-09, RF-11 | T-136, T-140 | ESC-03 |
| RN-13 | Confirmación bajo `FOR UPDATE` | RF-11 | T-140, T-141 | ESC-04 |
| RN-14 | "Primer disponible" | RF-12 | T-134 | ESC-06 |
| RN-15 | `Idempotency-Key` en POST críticos | RF-11, RF-20, RF-23, RF-30 | T-140, T-212, T-241 | ESC-26 |
| RN-16 | Ventana de cancelación | RF-13 | T-121, T-143 | ESC-18 |
| RN-17 | Transiciones válidas de estado | RF-15 | T-142 | ESC-24 |
| RN-18 | Citas `pending` y su expiración | RF-15 | T-145 | — |
| RN-19 | Un solo `in_chair` por barbero | RF-15, RF-19 | T-142, T-223 | ESC-08 |
| RN-20 | Gracia y sugerencia de `no_show` | RF-16 | T-144, T-249 | — |
| RN-21 | Bloqueo rápido sin traslapes | RF-21 | T-226 | ESC-15 |
| RN-22 | OTP: 6 dígitos, 5 min, 5 intentos | RF-10 | T-137 | ESC-05 |
| RN-23 | Límites de envío de OTP | RF-10 | T-137 | ESC-23 |
| RN-24 | Token de cliente restringido; dispositivo 30 días | RF-10, RF-13 | T-138 | ESC-07 |
| RN-25 | Consentimiento de datos y *opt-in* WhatsApp | RF-14, RF-35 | T-139, T-312 | — |
| RN-26 | *Walk-in* como cita con `queue_position` | RF-23 | T-240, T-241 | ESC-12 |
| RN-27 | FIFO y hueco que cabe completo | RF-23 | T-240 | ESC-12, ESC-13 |
| RN-28 | Recalculo de espera estimada | RF-24 | T-240, T-242 | ESC-14 |
| RN-29 | TV solo lectura y datos minimizados | RF-25 | T-243, T-245 | ESC-14 |
| RN-30 | Cobro solo desde `in_chair`, atómico | RF-20 | T-224 | ESC-09 |
| RN-31 | `total = barber + shop` | RF-29 | T-211 | ESC-09 |
| RN-32 | Redondeo *half-up* | RF-29 | T-211 | ESC-09 |
| RN-33 | Estrategia `percentage` | RF-29 | T-211 | ESC-09 |
| RN-34 | Estrategia `fixed_service` | RF-29 | T-211 | ESC-10 |
| RN-35 | Estrategia `chair_rental` | RF-29, RF-32 | T-211, T-321 | ESC-11 |
| RN-36 | *Snapshot* de la regla en la transacción | RF-30 | T-210, T-212 | — |
| RN-37 | Transacciones inmutables, reversos | RF-30 | T-210, T-213 | ESC-16 |
| RN-38 | Cierre de caja irreversible | RF-32 | T-322 | ESC-17 |
| RN-39 | Efectivo esperado vs. contado | RF-31, RF-32 | T-214, T-322 | ESC-17 |
| RN-40 | Métodos de pago configurables | RF-06, RF-20 | T-121, T-225 | — |
| RN-41 | Reglas del rescate de huecos | RF-34 | T-302, T-303, T-304 | ESC-19 |
| RN-42 | Primera aceptación gana | RF-34 | T-306 | ESC-19 |
| RN-43 | Ventana horaria y *opt-out* | RF-35 | T-304, T-312 | — |
| RN-44 | Límites por plan | RF-04, RF-37 | T-111, T-330 | ESC-20 |
| RN-45 | Tenant suspendido | RF-36, RF-37 | T-103, T-332 | — |
| RN-46 | Eventos auditables | RF-38 | T-146, T-244 | — |

**Cobertura de reglas de reserva (E-04, 2026-12-04):**

| Regla | Estado | Evidencia |
|---|---|---|
| RN-11 | Completado | `SlotHoldStore` + `RedisSlotHoldStore`/`CacheSlotHoldStore`, TTL 180 s; `SlotHoldTest` |
| RN-12 | Completado | El *hold* no crea cita; `ConfirmAppointment` puede confirmar sin *hold* si la franja sigue libre; `ZeroLoginBookingTest` |
| RN-13 | Completado | `AppointmentStore::lockBarber` + revalidación transaccional; `ConcurrentBookingTest` |
| RN-14 | Completado | `FirstAvailableSelector` con desempate por carga e id; `FirstAvailableSelectorTest` |
| RN-15 | Completado | Middleware `idempotency` + `ConfirmAppointment`; `ZeroLoginBookingTest`, `StaffCancelNoShowTest` |
| RN-16 | Completado | Ventana `cancel_window_minutes` en cancelación y reprogramación; `CustomerCancelTest` |
| RN-17 | Completado | `AppointmentStateMachine` y transición inválida `409`; `AppointmentStateMachineTest` |
| RN-18 | Completado | `appointments:expire-pending` cada minuto; `ExpirePendingTest` |
| RN-19 | Parcial | La máquina de estados admite `in_chair → completed`; la exclusividad por barbero se cierra en T-223 |
| RN-20 | Completado | `MarkNoShow` con gracia, endpoint de sugerencias y `appointments:suggest-no-show`; `StaffCancelNoShowTest` |
| RN-21 | Pendiente | Bloqueo rápido desde agenda en T-226 |
| RN-22 | Completado | OTP de 6 dígitos, 5 min, 5 intentos, almacenado como *hash*; `OtpTest` |
| RN-23 | Completado | Límites 3/h por teléfono y 10/h por IP; `OtpTest` |
| RN-24 | Completado | Token `customer:booking` con 30 días de vigencia; `OtpTest`, `ZeroLoginBookingTest` |
| RN-25 | Parcial | Consentimiento y *opt-in* registrados por `CustomerResolver`; políticas de privacidad en T-312 |

---

## 5. Historias de usuario → requisitos

| Historia | Requisitos | Fase |
|---|---|---|
| US-01 | RF-10, RF-11 | F1 |
| US-02 | RF-08, RF-12 | F1 |
| US-03 | RF-09 | F1 |
| US-04 | RF-13 | F1 |
| US-05 | RF-04, RF-05, RF-06, RF-07 | F1 |
| US-06 | RF-17, RF-39 | F1 |
| US-07 | RF-18 | F2 |
| US-08 | RF-19 | F2 |
| US-09 | RF-20 | F2 |
| US-10 | RF-21 | F2 |
| US-11 | RF-22 | F2 |
| US-12 | RF-23 | F2 |
| US-13 | RF-25 | F2 |
| US-14 | RF-26 | F2 |
| US-15 | RF-29, RF-30 | F2 |
| US-16 | RF-31, RF-32 | F3 |
| US-17 | RF-32 | F3 |
| US-18 | RF-34 | F3 |
| US-19 | RF-35 | F3 |
| US-20 | RF-36 | F3 |
| US-21 | RF-38 | F1 |
| US-22 | RF-40 | F3 |

---

## 6. Criterios Gherkin → fase → verificación

| Escenario | Fase | Requisitos | Prueba principal | Estado |
|---|---|---|---|---|
| ESC-01 Reserva Zero-Login exitosa | F1 | RF-08…11 | `tests/Feature/Booking/ZeroLoginBookingTest`, Playwright (T-165) | Completado (API; E2E en T-165) |
| ESC-02 El *hold* bloquea la franja | F1 | RF-09 | `tests/Feature/Booking/SlotHoldTest` | Completado (E-04) |
| ESC-03 El *hold* expira a los 180 s | F1 | RF-09 | `tests/Feature/Booking/SlotHoldTest` | Completado (E-04) |
| ESC-04 Concurrencia sin overbooking | F1 | RF-11 | `tests/Integration/Booking/ConcurrentBookingTest` | Completado (SQLite secuencial; MySQL/Docker pendiente) |
| ESC-05 OTP inválido o vencido | F1 | RF-10 | `tests/Feature/Booking/OtpTest` | Completado (E-04) |
| ESC-06 Primer disponible | F1 | RF-12 | `tests/Unit/Domain/Scheduling/FirstAvailableSelectorTest` | Completado (E-04) |
| ESC-07 Aislamiento multi-tenant | F1 | RF-02 | `tests/Integration/Tenancy/TenantIsolationTest` | Completado (E-02) |
| ESC-08 Cliente en Silla en un toque | F2 | RF-19 | `tests/Feature/Chair/StartServiceTest` | Pendiente |
| ESC-09 Cobro con comisión porcentual | F2 | RF-20, RF-29 | `tests/Feature/Chair/CompleteAndChargeTest` | Pendiente |
| ESC-10 Comisión fija por servicio | F2 | RF-29 | `tests/Unit/Domain/Billing/CommissionEngineTest` | Pendiente |
| ESC-11 Alquiler de silla en el cierre | F3 | RF-29, RF-32 | `tests/Unit/Domain/Billing/CashClosingCalculatorTest` | Pendiente |
| ESC-12 *Walk-in* insertado en un hueco | F2 | RF-23 | `tests/Unit/Domain/Queue/WalkInPlacerTest` | Pendiente |
| ESC-13 *Walk-in* sin hueco suficiente | F2 | RF-23 | `tests/Unit/Domain/Queue/WalkInPlacerTest` | Pendiente |
| ESC-14 Pantalla de TV en tiempo real | F2 | RF-24, RF-25, RF-27 | `tests/Realtime/TvBoardTest`, `tests/Load/ws-latency.js` | Pendiente |
| ESC-15 Bloqueo rápido de tiempo | F2 | RF-21 | `tests/Feature/Chair/QuickBlockTest` | Pendiente |
| ESC-16 Transacciones inmutables y reverso | F2 | RF-30 | `tests/Feature/Billing/ReversalTest` | Pendiente |
| ESC-17 Cierre de caja | F3 | RF-32 | `tests/Feature/Billing/CloseCashRegisterTest` | Pendiente |
| ESC-18 Cancelación por el cliente en ventana | F1 | RF-13 | `tests/Feature/Booking/CustomerCancelTest` | Completado (E-04) |
| ESC-19 Rescate de hueco muerto | F3 | RF-34 | `tests/Feature/Rescue/GapOfferTest` | Pendiente |
| ESC-20 Límite del plan | F3 | RF-37 | `tests/Feature/Tenancy/PlanLimitsTest` | Pendiente |
| ESC-21 Reconexión y resincronización | F2 | RF-28 | `tests/Feature/Realtime/SnapshotTest`, `test/realtime/reconnect_test.dart` | Pendiente |
| ESC-22 Permisos por rol | F1 | RF-03 | `tests/Feature/Auth/RolePermissionsTest` | Completado (E-02) |
| ESC-23 Límite de envíos de OTP | F1 | RF-10 | `tests/Feature/Booking/OtpTest` | Completado (E-04) |
| ESC-24 Transición de estado inválida | F1 | RF-15 | `tests/Unit/Domain/Scheduling/AppointmentStateMachineTest` | Completado (E-04) |
| ESC-25 Redis no disponible | F2 | RF-28, RNF-15 | `tests/Integration/Resilience/RedisDownTest` | Pendiente |
| ESC-26 Idempotencia al cobrar | F2 | RF-30 | `tests/Feature/Billing/IdempotentChargeTest` | Pendiente |

---

## 7. Cobertura por fase

| Fase | Requisitos funcionales | Escenarios | Épicas | Release gate |
|---|---|---|---|---|
| F0 — Cimientos | — | — | E-01 | G1, G2 |
| F1 — MVP Core | RF-01…RF-17, RF-38, RF-39 (19) | ESC-01…07, 18, 22, 23, 24 (11) | E-02…E-07 | G3 (F1) |
| F2 — Tiempo real y movilidad | RF-18…RF-31 (14) | ESC-08…10, 12…16, 21, 25, 26 (11) | E-08…E-12 | G3 (F2) |
| F3 — Automatización y monetización | RF-32…RF-37, RF-40, RF-41 (8) | ESC-11, 17, 19, 20 (4) | E-13…E-17 | G3 (F3), G4 |
| **Total** | **41** | **26** | | |

### 7.1 Estado de E-01 (F0) al 2026-11-17

| Tarea | Estado | Evidencia principal | Pendiente |
|---|---|---|---|
| T-001…T-004 | `[x]` | `00-constitucion.md`, `01-spec.md`, `02-plan.md`, `03-tasks.md`, este documento | — |
| T-005 | `[x]` | `backend/`, `composer quality` en verde (Pint, Larastan 8, audit, 14 pruebas) | — |
| T-006 | `[x]` | `backend/tests/Architecture/LayersTest.php` | — |
| T-007 | `[x]` | Acta G1/G2 del 2026-11-17 (`01-spec.md` §12/§14, `02-plan.md` §14) | — |
| T-008 | `[~]` | `spikes/t008/latency-40.json`, ADR-004 | Dispositivo real y carga (T-206/T-207) |
| T-009 | `[x]` | `spikes/t009/*`, ADR-005 aplicado | Presupuesto de la página Blade en T-164 (F1) |
| T-010 | `[x]` | `compose.yaml`, `infra/docker/*`; stack de 6 servicios arriba, `migrate:fresh --seed` y `/api/v1/health` 200 (T-100) | — |
| T-011 | `[x]` | `.github/workflows/ci.yml`, `infra/github/branch-protection.json`, `docs/ci.md`; CI verde (run 44215818457) y `main` protegida | — |
| T-012 | `[x]` | `mobile/` (6 paquetes), `flutter analyze` limpio, 25 pruebas | — |
| T-013 | `[x]` | `docs/adr/ADR-001…007`, `ADR-010` | — |
| T-014 | `[x]` | `app/Infrastructure/Observability/`, `/api/v1/health` | — |
| T-100 | `[x]` | Docker Compose, CI remoto y protección de rama verificados el 2026-11-17; PR #1 y #2 fusionados con *squash* | — |

### 7.2 Estado de E-02 (F1) al 2026-11-23

| Tarea | Estado | Evidencia principal | Pendiente |
|---|---|---|---|
| T-101 | `[x]` | Migración/modelo/factory de `tenants`, `TenantDomain`, `TenantSettings`; `ProvisionTenantTest` | — |
| T-102 | `[x]` | `BelongsToTenant` + `TenantScope` *fail-closed*; aislamiento de lectura/escritura y `tenant_id` del cliente ignorado | — |
| T-103 | `[x]` | `ResolveTenant` (solo `Host`) + caché de dominio + `EnsureTenantActive`; `ResolveTenantTest` | — |
| T-104 | `[x]` | `TenantContext` *scoped* + `TenantAwareJob`; prueba de restauración/liberación | — |
| T-105 | `[x]` | `TenantCache` con prefijo `t:{tenantId}:`; prueba de aislamiento de claves | — |
| T-106 | `[x]` | `tenant:create` + `ProvisionTenant`; defaults `America/Bogota`, `COP`, cuadrícula 15 min | — |
| T-107 | `[x]` | Migración de `users` (tenant, rol, comisión, único por tenant) + Sanctum 4.5.0 | — |
| T-108 | `[x]` | `login`/`logout`/`me` y listado/revocación de dispositivos, *throttle* y auditoría; `StaffAuthTest` | — |
| T-109 | `[x]` | `StaffPolicy` + `EnsureStaffToken`; `RolePermissionsTest` | — |
| T-110 | `[x]` | `TenantIsolationTest` (HTTP, caché, colas y canales) en CI | Extensión a citas en T-202 (F2) |
| T-111 | `[x]` | `ManageBarber` + `BarberController` + `PlanGate`; `BarbersTest` y `PlanGateTest` | Reasignación real de citas al existir T-130/T-140; UI en T-151 |

**Calidad ejecutada el 2026-11-23:** Pint limpio, PHPStan nivel 8 sin errores, Pest **63 pruebas / 251 aserciones**,
`migrate:fresh --seed` correcto sobre SQLite. Cambio de alcance **CC-03**: el cliente no usa Flutter y
`mobile/apps/client_pwa` se elimina; Flutter queda solo para la app del barbero.

### 7.3 Estado de E-03 (F1) al 2026-12-02

| Tarea | Estado | Evidencia principal | Pendiente |
|---|---|---|---|
| T-120 | `[x]` | Migración/modelo `Service`; `ManageService` + `ServiceController` (listar, crear, ver, editar, activar/desactivar); `CatalogCache` con clave `t:{tenantId}:catalog` (TTL 1 h) invalidada en cada mutación; `ServicesTest` | UI de servicios en T-151 |
| T-121 | `[x]` | `TenantSettings` con `business_hours` (7 días), `brand`, cuadrícula, antelaciones, cancelación, gracia y métodos de pago; `UpdateTenantSettings` + `SettingsController` (`GET/PATCH /api/v1/admin/settings`); `SettingsTest`, `TenantSettingsTest` | UI de configuración en T-151 |
| T-122 | `[x]` | Migraciones/modelos `barber_schedules` y `time_blocks`; `ManageSchedule` valida horario de atención y traslapes; `ManageTimeBlock` valida rango/traslapes y normaliza a UTC; endpoints anidados bajo `/admin/barbers/{barber}`; `SchedulesTest`, `TimeBlocksTest`, `ScheduleWindowTest` | Integración con disponibilidad y agenda en T-132/T-152 |
| T-123 | `[x]` | `DatabaseSeeder` idempotente: tenant `demo.fadespace.test`, administrador, 3 barberos con comisiones distintas, 4 servicios y horarios de lunes a sábado en dos franjas; `DatabaseSeederTest` | — |

**Calidad ejecutada el 2026-12-02:** `composer quality` en verde (Pint, PHPStan nivel 8, `composer audit` sin
avisos y Pest **95 pruebas / 432 aserciones**); `migrate:fresh --seed` y segunda ejecución de `db:seed` sin
duplicados sobre SQLite. Detalle en
`docs/status/E-03-report.md`. La validación sobre MySQL/Docker queda pendiente porque el motor Docker no estaba
disponible en la máquina.

### 7.4 Estado de E-04 (F1) al 2026-12-04

| Tarea | Estado | Evidencia principal | Pendiente |
|---|---|---|---|
| T-130 | `[x]` | Migraciones/modelos `customers`, `appointments`, `appointment_services`; índices de agenda y *snapshots*; `CustomerFactory`, `AppointmentFactory` | — |
| T-131 | `[x]` | `Money` (`bcmath`), `TimeRange`, `RateCounter`; `PhoneNumber` y `Clock` reutilizados; `MoneyTest`, `PhoneNumberTest` | — |
| T-132 | `[x]` | `SlotGrid`, `AvailabilityCalculator`, `ServiceDuration`; `SlotGridTest`, `AvailabilityCalculatorTest` | — |
| T-133 | `[x]` | `GetAvailability` + `GET /api/v1/public/availability` con consultas en lote; `AvailabilityTest` | UI en T-161 |
| T-134 | `[x]` | `FirstAvailableSelector` (`select`/`selectAt`); `FirstAvailableSelectorTest` | — |
| T-135 | `[x]` | `RedisSlotHoldStore` con Lua atómico y `CacheSlotHoldStore` de respaldo | Validación con Redis real |
| T-136 | `[x]` | `CreateSlotHold` + endpoints `POST/DELETE /public/holds`; disponibilidad excluye *holds*; `SlotHoldTest` | UI en T-161 |
| T-137 | `[x]` | `RedisOtpStore` hasheado, `OtpChannel` (`log`/`sms`), límites por teléfono/IP; `OtpTest` | Proveedor SMS real (ADR-006) |
| T-138 | `[x]` | `otp/request` y `otp/verify`; token Sanctum `customer:booking` de 30 días; `OtpTest` | UI en T-162 |
| T-139 | `[x]` | `CustomerResolver` con *upsert* por teléfono, consentimiento y *opt-in*; cubierto en `OtpTest`/`ZeroLoginBookingTest` | — |
| T-140 | `[x]` | `ConfirmAppointment`: *lock* por barbero, revalidación, *snapshot*, idempotencia, auditoría y evento; `ZeroLoginBookingTest` | — |
| T-141 | `[x]` | `ConcurrentBookingTest`: 50 confirmaciones y 50 *holds* → 1 éxito y 49 `409` (secuencial en SQLite) | Repetir con procesos reales en MySQL/Docker |
| T-142 | `[x]` | Enums de cita + `AppointmentStateMachine`; `AppointmentStateMachineTest` | Exclusividad de `in_chair` en T-223 |
| T-143 | `[x]` | Cancelación/reprogramación con ventana y pertenencia; `CustomerCancelTest` | UI en T-163 |
| T-144 | `[x]` | Cancelación por personal, `MarkNoShow`, sugerencias y `appointments:suggest-no-show`; `StaffCancelNoShowTest` | Acción visual en T-249 |
| T-145 | `[x]` | `appointments:expire-pending` cada minuto; `ExpirePendingTest` | — |
| T-146 | `[x]` | `AuditRecorder` integrado en identidad, catálogo, configuración y citas; aserciones en las suites | Vista de auditoría en T-154 |

**Calidad ejecutada el 2026-12-04:** Pint limpio, PHPStan nivel 8 sin errores, `composer audit` sin avisos y Pest
**167 pruebas / 882 aserciones** en verde. Detalle en `docs/status/E-04-report.md`. La prueba 50-way se ejecutó de
forma secuencial sobre SQLite; Redis y MySQL/Docker no estaban disponibles en la máquina.

### 7.5 Estado de E-05 (F1) al 2026-12-15

| Tarea | Estado | Evidencia principal | Pendiente |
|---|---|---|---|
| T-150 | `[x]` | `routes/web.php` con `tenant`/`tenant.active`; `Livewire/Auth/Login`, `LogoutController` y `EnsureDashboardAdmin`; layouts `app`/`guest` con navegación responsive; `DashboardAuthTest` | Checklist 360 px en T-343 |
| T-151 | `[x]` | `Livewire/Admin/{Barbers,Services,Schedules,Settings}` sobre `ManageBarber`, `ManageService`, `ManageSchedule` y `UpdateTenantSettings`; `CatalogAdminTest` | — |
| T-152 | `[x]` | `Livewire/Admin/Agenda` crea con `ConfirmAppointment`, mueve con `RescheduleAppointment` y cancela con `CancelAppointment`; `AgendaTest` | Reordenar tras la E-06 si hace falta |
| T-153 | `[x]` | `Domain/Scheduling/{AppointmentMetric,ChairOccupancy,DailyMetrics,DailyMetricsCalculator}`, `Application/Dashboard/GetDailyMetrics`; `DailyMetricsCalculatorTest`, `DashboardTest` | — |
| T-154 | `[x]` | `Livewire/Admin/Audit`, `Application/Audit/GetAuditTrail` y `EloquentAuditLogReader` con filtros y paginación; `AuditTrailTest` | — |

**Calidad ejecutada el 2026-12-15:** Pint limpio, PHPStan nivel 8 sin errores, `composer audit --locked` sin
avisos y Pest **204 pruebas / 1035 aserciones** en verde. Se registra ADR-011 y CC-06 (§8.10 de `01-spec.md`).
Detalle en `docs/status/E-05-report.md`. La verificación visual en dispositivos reales (360 px) queda para T-343.

---

## 8. Registro de cambios

| Versión | Fecha | Cambio | Autor |
|---|---|---|---|
| 1.0 | 2026-11-14 | Versión inicial de la documentación SEDD de FadeSpace | Diego Alejandro Zamora Gallego |
| 1.1 | 2026-11-14 | Avance de E-01: T-005, T-006, T-012, T-013 y T-014 completadas; T-008…T-011 en curso con evidencia en `spikes/`; ADR-001…007 y 010 registrados | Diego Alejandro Zamora Gallego |
| 1.2 | 2026-11-17 | Cierre de E-01: T-007 aprobada (G1/G2); T-009 con ADR-005 aplicado; T-160…T-165 re-planificadas a Blade/Alpine; alta de T-100 (traslado de T-010/T-011); RNF-06 pasa a ≤ 250 KB/TTI ≤ 3 s | Diego Alejandro Zamora Gallego |
| 1.3 | 2026-11-17 | T-100 completada: T-010 y T-011 pasan a `[x]`; CI remoto verde y `main` protegida con 3 checks obligatorios; C-08, C-15, RNF-13 y RNF-18 actualizados | Diego Alejandro Zamora Gallego |
| 1.4 | 2026-11-23 | **E-02 cerrada:** T-101…T-111 en `[x]`; RF-01…RF-04, RNF-04/RNF-10/RNF-16, C-03/C-12/C-15, ESC-07 y ESC-22 actualizados. **CC-03:** el cliente no usa Flutter; se elimina `client_pwa` y RNF-06 se ajusta | Diego Alejandro Zamora Gallego |
| 1.5 | 2026-12-02 | **E-03 cerrada:** T-120…T-123 en `[x]`; RF-05/RF-06/RF-07, RN-05/RN-06/RN-09/RN-10/RN-16/RN-40, C-13/C-15, RNF-13/RNF-14 y RNF-16 actualizados; nueva §7.3 con evidencia y calidad (95 pruebas / 432 aserciones) | Diego Alejandro Zamora Gallego |
| 1.6 | 2026-12-04 | **E-04 cerrada:** T-130…T-146 en `[x]`; RF-08…RF-16, RN-11…RN-25, C-04/C-05/C-11/C-13/C-14/C-15/C-18, RNF-13/RNF-14, ESC-01…06/18/23/24 actualizados; nueva §7.4 con evidencia y calidad (167 pruebas / 882 aserciones) | Diego Alejandro Zamora Gallego |
| 1.7 | 2026-12-15 | **E-05 cerrada:** T-150…T-154 en `[x]`; RF-04…RF-07/RF-17/RF-38/RF-39, RNF-08/RNF-13 y C-14/C-17 actualizados; ADR-011 y CC-06 registrados; nueva §7.5 con evidencia y calidad (204 pruebas / 1035 aserciones) | Diego Alejandro Zamora Gallego |
