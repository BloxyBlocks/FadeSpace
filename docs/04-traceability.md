# Matriz de trazabilidad — FadeSpace

**Versión:** 2.1  
**Estado:** F0 cerrada en G2 (2026-11-17) · infraestructura validada en entorno real (T-100) · **E-02 cerrada (2026-11-23)** · **E-03 cerrada (2026-12-02)** · **E-04 cerrada (2026-12-04)** · **E-05 cerrada (2026-12-15)** · **E-06 cerrada con T-164 parcial (2026-12-17)** · **E-07 con T-171 completada y T-170/T-172 parciales (2026-12-19)** · **E-08 implementada en local (2026-12-25)** · **revisión de consistencia (2026-12-27)** · F1 en curso  
**Autor:** Diego Alejandro Zamora Gallego  
**Regla:** ningún requisito se cierra en G4 sin módulo, tarea y prueba asociados (C-02).  
**Decisiones y pendientes:** lo que falta por decidir o cerrar (D-01…D-11, P-01…P-15) se centraliza en [`05-decisiones-y-pendientes.md`](05-decisiones-y-pendientes.md).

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
| C-03 | Aislamiento multi-tenant | `TenantScope`, `TenantCache`, canales autorizados; suite de fuga en CI | T-102, T-103, T-104, T-105, T-110, T-202 | Cumple (F1, E-02; suite de aislamiento en CI; E-08: canales Reverb `tenant.{id}.*` autorizados por tenant y pruebas de tokens ajenos) |
| C-04 | Integridad transaccional e idempotencia | `DB::transaction`, `Idempotency-Key`, `afterCommit`; pruebas de integración | T-140, T-203, T-212, T-224 | Cumple en F1 (confirmación idempotente, eventos `afterCommit`, carrera 50-way sobre MySQL 8.4 real 1×201/49×409 y 1 cita; E-08: 8 broadcasts `ShouldDispatchAfterCommit` y fallo de negocio sin emisión; cobros en F2) |
| C-05 | Cero overbooking | *Hold* (Lua) + `FOR UPDATE`; prueba de concurrencia | T-135, T-136, T-140, T-141 | Cumple en F1 local (hold atómico/fallback, `lockBarber()` como primera lectura y revalidación; 50-way MySQL/Redis reales 1×201/49×409; falta repetir en staging público) |
| C-06 | Dinero exacto e inmutable | `Money` (`bcmath`), tabla de solo inserción, reversos; pruebas de propiedades | T-131, T-210, T-211, T-212, T-213 | Pendiente |
| C-07 | Clean Architecture | Pruebas de arquitectura en CI | T-006 | Completado (F0) |
| C-08 | Estándares de código | Pint (PSR-12), Larastan nivel 8, `flutter analyze` en CI | T-005, T-011, T-012, T-100 | Cumple (CI remoto verde y protección de `main` aplicada) |
| C-09 | Tiempo real < 200 ms | Métrica `emitted_at`, monitor sintético y carga WS | T-008, T-203, T-206, T-207 | Cumple en local (E-08: sonda 40/40 eventos p95 **19,293 ms**; carga 1.000 conexiones / 10.000 entregas p95 **42 ms**; `spikes/t008/latency-40.json` p95 18,820 ms; falta staging público y dispositivo real T-008/T-170) |
| C-10 | Mobile-first y ergonomía | Embudo de reserva mobile-first 360 px, tema de Modo Silla, *golden tests*, checklist 360 px | T-012, T-160, T-220, T-223, T-225, T-343 | En curso (F1: página de reserva Blade/Alpine mobile-first 360 px en E-06; checklist 360 px en T-343) |
| C-11 | Zero-Login seguro | OTP con *hash*, límites de tasa, token de alcance limitado | T-137, T-138 | Cumple en F1 (OTP hasheado, 3/h por teléfono y 10/h por IP, token `customer:booking` de 30 días) |
| C-12 | Seguridad y privacidad | Autenticación, consentimiento, anonimización, revisión OWASP | T-108, T-139, T-312, T-341, T-342 | En curso (F1: autenticación de personal con Sanctum; OWASP y anonimización en T-341/T-342) |
| C-13 | Rendimiento y recursos | Índices, caché Redis, `preventLazyLoading`, presupuesto de la página de reserva | T-105, T-120, T-130, T-133, T-164 | En curso (F1: caché de catálogo `t:{tid}:catalog`; índices de agenda y consultas en lote en T-130/T-133; presupuesto web automatizado con Lighthouse CI en E-06 — 113.281 B y TTI ≤ 1,57 s; WebPageTest real pendiente) |
| C-14 | Observabilidad y auditoría | `RequestContext`, logs JSON, `audit_logs` | T-014, T-146, T-154 | Completado (F0, base; E-04 audita confirmación, cancelación, reprogramación, no-show y expiración; E-05 expone la vista filtrable) |
| C-15 | Calidad verificable | CI obligatorio; DoD por tarea; suites críticas (aislamiento, concurrencia, dinero) | T-011, T-100, T-110, T-141 | Cumple en F0/F1 (checks obligatorios en `main`; aislamiento en E-02; carrera 50-way sobre MySQL real y carga k6 en E-07; dinero en F2) |
| C-16 | Puertas de aprobación | Revisión humana en G1-G4 y *release gates* | T-007, T-172, T-251, T-346 | En curso (G1/G2 aprobadas 2026-11-17; G3 de F1 verificada pero pendiente de aprobación humana; G4 pendiente) |
| C-17 | Simplicidad sostenible | ADR por dependencia; backlog separado | T-013, T-345 | Cumple (F0: ADR-001…007 y 010; E-05: ADR-011; E-07: ADR-009 escrito y aplicado en local, pendiente de ratificación en G3; E-08: sin librerías PHP nuevas, `ext-ev` para Reverb en la imagen; actualizaciones de seguridad `league/commonmark` 2.11.5, `predis/predis` 3.8.2, `nesbot/carbon` 3.17.0 y `symfony/translation` 8.2.2) |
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
| RF-08 | `Domain/Scheduling/{SlotGrid,AvailabilityCalculator}`, `Application/Booking/GetAvailability`, `Http/Controllers/Api/V1/Public/AvailabilityController`; `resources/views/booking/show.blade.php`, `resources/js/booking/{booking-app,api}.js` | T-132, T-133, T-161 | `tests/Unit/Domain/Scheduling/{SlotGridTest,AvailabilityCalculatorTest}`, `tests/Feature/Booking/AvailabilityTest`, `tests/Feature/Booking/BookingPageTest`, `tests/e2e/booking.spec.js` | F1 | Completado (F1 — API y UI) |
| RF-09 | `Infrastructure/Booking/{RedisSlotHoldStore,CacheSlotHoldStore}`, `Application/Booking/CreateSlotHold`, `Http/Controllers/Api/V1/Public/HoldController`; `resources/js/booking/booking-app.js` | T-135, T-136, T-161 | `tests/Feature/Booking/SlotHoldTest`, `tests/e2e/booking.spec.js` | F1 | Completado (F1 — API y UI con *hold* y cuenta regresiva) |
| RF-10 | `Infrastructure/Booking/{RedisOtpStore,LogOtpChannel,SmsOtpChannel}`, `Application/Booking/RequestOtp`/`VerifyOtp`, `Http/Controllers/Api/V1/Public/OtpController`; `resources/views/booking/show.blade.php`, `resources/js/booking/booking-app.js` | T-137, T-138, T-162 | `tests/Feature/Booking/OtpTest`, `tests/Feature/Booking/BookingPageTest`, `tests/e2e/booking.spec.js` | F1 | Completado (F1 — API y UI) |
| RF-11 | `Application/Booking/ConfirmAppointment` + `ResolveBookableSlot`, `Http/Controllers/Api/V1/Public/AppointmentController`; `resources/js/booking/booking-app.js` | T-140, T-141, T-162 | `tests/Feature/Booking/ZeroLoginBookingTest`, `tests/Integration/Booking/ConcurrentBookingTest`, `tests/Feature/Booking/BookingPageTest`, `tests/e2e/booking.spec.js`; `docs/status/evidence/E-07/concurrency-race.json` | F1 | Completado (F1 — API, UI E-06 y concurrencia 50-way validada en E-07 sobre MySQL 8.4.3 + Redis reales: 1×201 / 49×409 / 1 cita; falta repetir en *staging* T-170) |
| RF-12 | `Domain/Scheduling/FirstAvailableSelector`; `resources/views/booking/show.blade.php` (opción "Primer disponible") | T-134, T-161 | `tests/Unit/Domain/Scheduling/FirstAvailableSelectorTest`, `tests/Feature/Booking/BookingPageTest`, `tests/e2e/booking.spec.js` | F1 | Completado (F1 — dominio y UI) |
| RF-13 | `Application/Booking/{CancelAppointment,RescheduleAppointment}`, `Http/Controllers/Api/V1/Public/CustomerAppointmentController`; `resources/views/booking/appointments.blade.php`, `resources/js/booking/appointments-app.js` | T-143, T-163 | `tests/Feature/Booking/CustomerCancelTest`, `tests/Feature/Booking/BookingPageTest`, `tests/e2e/booking.spec.js` | F1 | Completado (F1 — API y UI) |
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
| RF-25 | `Livewire/Tv/QueueBoard`, `display_devices` (base E-08: `DisplayDevice`, `DisplayDeviceTokens`, `realtime:display-token`, canal `queue`/snapshot) | T-204, T-243, T-244, T-245 | `tests/Feature/Realtime/{ChannelAuthorizationTest,SnapshotTest}` (base E-08); pendientes `tests/Feature/Display/DisplayTokenTest`, `tests/Realtime/TvBoardTest` | F2 | En curso (E-08: base de `display_devices`, hash SHA-256, revocación, autorización de canal `queue` y *snapshot* con datos minimizados; faltan gestión/auditoría T-243/T-244 y vista TV T-245) |
| RF-26 | `resources/views/queue/` | T-248 | `tests/Feature/Queue/QueueStatusTest` | F2 | Pendiente |

### Tiempo real

| Req. | Módulo principal | Tarea | Prueba / verificación | Fase | Estado |
|---|---|---|---|---|---|
| RF-27 | `backend/app/Infrastructure/Realtime/*` (`Broadcasts/*`, `RealtimeBroadcaster`, `RealtimeServiceProvider`), `Http/Controllers/Api/V1/Realtime/*`, `routes/channels.php`, `mobile/packages/fadespace_realtime` | T-201, T-202, T-203, T-204, T-206, T-207 | `tests/Feature/Realtime/{BroadcastDeliveryTest,ChannelAuthorizationTest,ProbeCommandTest}`, `mobile/packages/fadespace_realtime/test/realtime_latency_monitor_test.dart`, `tests/Load/ws-latency.mjs` + `docs/status/evidence/E-08/{ws-latency-1000,latency-probe}.json` | F2 | Implementado en local (E-08; T-008 `[~]` por dispositivo real y staging público pendiente) |
| RF-28 | Endpoints de *snapshot* (`GET /api/v1/realtime/snapshots/{barber/{barber}/agenda,queue,availability}`), `RealtimePollingFallback` y reconexión de `fadespace_realtime` | T-205, T-208, T-228 | `tests/Feature/Realtime/SnapshotTest`, `tests/Integration/Resilience/RedisDownTest`, `mobile/packages/fadespace_realtime/test/{realtime_client_test,realtime_polling_fallback_test}.dart` | F2 | Implementado en local (E-08; integración en app del barbero en T-222/T-228) |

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
| RNF-01 | Reverb, `emitted_at`, monitor sintético (`RealtimeLatencyMonitor`, `realtime:probe`, `tool/latency_probe.dart`) | T-008, T-203, T-206, T-207, T-344 | `docs/status/evidence/E-08/latency-probe.json` (40/40 eventos, p95 **19,293 ms** < 200 ms), `ws-latency-1000.json` (1.000/1.000 conexiones, 10.000 entregas, p95 **42 ms**) + `spikes/t008/latency-40.json` (p95 18,820 ms) + `mobile/.../test/realtime_latency_monitor_test.dart` | Cumple en local (E-08; medición *loopback*; falta staging público y dispositivo real T-008/T-170) |
| RNF-02 | Consultas indexadas, `GetAvailability`, `ConfirmAppointment`; carga WebSocket Reverb | T-133, T-171, T-207 | k6 (T-171, MySQL 8.4.3 + Redis reales): disponibilidad 1.000 iteraciones a 50 req/s, `docs/status/evidence/E-07/load-availability-summary.json` p95 **84,93 ms** (< 300 ms), errores 0,1 %; confirmación 20 VUs / 400 iteraciones, `load-confirmation-summary.json` p95 **413,79 ms** (< 600 ms), 0 errores; carrera `concurrency-race.json` 1×201/49×409; E-08 `ws-latency-1000.json`: 1.000 conexiones, p95 **42 ms** | Cumple en local (F1 — E-07; E-08 WebSocket; falta medir en staging público, T-170) |
| RNF-03 | `RedisSlotHoldStore` + `FOR UPDATE` | T-141 | `tests/Integration/Booking/ConcurrentBookingTest` (50-way) + `docs/status/evidence/E-07/concurrency-race.json` (MySQL 8.4.3 y Redis reales, 50 simultáneas → 1×201, 49×409, 1 cita) | Completado (F1 — E-07; validado con procesos reales en local; falta repetir en *staging* público T-170) |
| RNF-04 | `TenantScope`, `TenantCache`, `TenantAwareJob`, canales autorizados | T-110 | `tests/Integration/Tenancy/TenantIsolationTest` (HTTP, caché, colas y canales) | Cumple (F1 — E-02) |
| RNF-05 | Despliegue, monitoreo, alertas | T-170 | ADR-009, `compose.staging.yaml`, `scripts/deploy-staging.sh`, `renew-tls.sh`, runbook de despliegue y monitor externo definido; `compose config` válido y respaldo/restauración probados en local | Parcial (F1 — E-07: artefactos creados y validados en local; falta desplegar en VPS real con DNS/TLS y activar monitoreo/alertas) |
| RNF-06 | Página de reserva Blade/Alpine con ≤ 250 KB en primera carga y TTI ≤ 3 s en 3G rápida (ADR-005); el cliente no usa Flutter | T-009, T-160, T-164, T-165 | `spikes/t009/` (2,32 MB descartan Flutter Web) + `lighthouserc.cjs`/job `booking-web` (Lighthouse CI 3 corridas: 113.281 B y TTI 1,42–1,57 s) + `tests/e2e/booking.spec.js` (3/3; reserva recurrente 2.079 ms) + `BookingPageTest` (HTML crítico gzip ≤ 14 KB) | Parcial (F1 — E-06: presupuesto y E2E en verde en local; verificación WebPageTest con dispositivo real pendiente) |
| RNF-07 | `barber_app/.../chair_mode`, `fadespace_ui` | T-220, T-223, T-225 | *Golden tests* + prueba manual con cronómetro | Pendiente |
| RNF-08 | Layouts responsive, apps Android 8+/iOS 15+ | T-012, T-150, T-229, T-343 | `tests/Feature/Admin/DashboardAuthTest` (rutas) + checklist 360 px y dispositivos reales | En curso (F1: layout del panel con menú colapsable; checklist en T-343) |
| RNF-09 | `fadespace_ui`, vistas Blade/Livewire | T-343 | Checklist WCAG 2.1 AA + pruebas de semántica | Pendiente |
| RNF-10 | Sanctum, `RateLimiter`, TLS/WSS | T-108, T-342 | `tests/Feature/Auth/*`, checklist OWASP ASVS | En curso (F1: login, token y *throttle* implementados; ASVS en T-342) |
| RNF-11 | Consentimiento, anonimización, minimización | T-139, T-341 | `tests/Feature/Privacy/*` + revisión documental | Pendiente |
| RNF-12 | `RequestContext`, logs JSON, métricas | T-014, T-206 | `tests/Feature/Observability/*` (formato JSON y enmascarado) + `RealtimeLatencyMonitor`/`realtime:probe` + log estructurado `realtime.broadcast_failed` (`RedisDownTest`) + runbook `docs/runbooks/realtime-monitoring.md` y alertas configuradas | En curso (F0 base y E-08 monitor sintético; activación de alertas externas en T-170/T-344) |
| RNF-13 | Pint, Larastan, `flutter analyze`, cobertura | T-005, T-011 | `composer quality` (Pint + PHPStan 8 + `composer audit --locked` sin avisos + Pest **243/1487**) y `fadespace_realtime` con `flutter analyze` limpio + **16 pruebas**; job `booking-web` (Vite, Playwright, Lighthouse CI) validado en local + pipeline de CI remoto | Cumple en F0/F1 (run 44215818457 verde; E-08 actualizaciones de seguridad `league/commonmark` 2.11.5 y `predis/predis` 3.8.2; 2026-12-27 `nesbot/carbon` 3.17.0 y `symfony/translation` 8.2.2 con auditoría limpia y Pest 243/1487; jobs `booking-web`/`infra` y cambios E-06…E-08 pendientes de primer run remoto; cobertura formal pendiente P-11) |
| RNF-14 | Índices, `preventLazyLoading`, *eager loading* | T-005, T-120, T-122, T-130, T-133 | `preventLazyLoading` activo en `EloquentServiceProvider`; índices `(tenant_id, is_active)`, `(tenant_id, barber_id, weekday)`, `(tenant_id, barber_id, starts_at)` y los de agenda `(tenant_id, barber_id, scheduled_date, status)` / `(tenant_id, status, scheduled_start)`; consultas en lote y `EXPLAIN` en F1 | En curso (F0; índices de catálogo/horarios en E-03 y de agenda en E-04; `EXPLAIN` formal pendiente) |
| RNF-15 | Degradación segura sin Redis/Reverb; `RealtimeBroadcaster` no revierte negocio; `RealtimePollingFallback` con sondeo cada 15 s; locking MySQL | T-208, T-228, T-344 | `tests/Integration/Resilience/RedisDownTest` (ESC-25, fallo de broadcast simulado: cita persistida/auditada, 409 al reintentar, warning `realtime.broadcast_failed`), `mobile/.../test/realtime_polling_fallback_test.dart` (15 s, pausa/reanudación, sin solaparse, errores) + locking MySQL 50-way E-07 (`concurrency-race.json`) | Cumple en local (E-08: fallo simulado + sondeo; falta prueba E2E con Redis realmente caído en staging, T-344) |
| RNF-16 | l10n `es-CO`, `COP`, `America/Bogota` | T-012, T-106, T-121 | ARB `es`/`es_CO` + `flutter gen-l10n`; `TenantSettings` con valores por defecto en `tenant:create` y esquema completo en E-03 | En curso (F1: defaults en E-02 y configuración validada en E-03; l10n desde F0) |
| RNF-17 | Respaldos MySQL y restauración | T-170, T-345 | `scripts/{backup-mysql,restore-mysql,verify-backup-restore}.sh`, `infra/systemd/fadespace-backup.{service,timer}`, `docs/runbooks/backup-restore.md`; simulacro local `docs/status/evidence/E-07/backup-restore-drill.txt` (18 tablas, 3.847 filas, 0 discrepancias, SHA-256) y `backup-tamper-check.txt` | Parcial (F1 — E-07: validado en local en modo `native`; falta ejecución programada en VPS con Docker/systemd, copia externa `rclone` y PITR con *binlog*) |
| RNF-18 | Aplicación *stateless*, Reverb con Redis | T-010, T-100, T-201 | `compose.yaml`/`compose.staging.yaml` (servicio `reverb` con healthcheck `/up`, proxy Nginx `/app/`), `infra/supervisor/reverb.conf`, escalado validado con 2 y 5 nodos Redis (`ws-latency-1000.json`) | Cumple en local (T-100: stack, *seed* y Reverb validados; E-08: escalado horizontal y config validada; `docker build`/`compose up` en VPS pendiente T-170) |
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
| RN-29 | TV solo lectura y datos minimizados | RF-25 | T-204, T-205, T-243, T-245 | ESC-14 |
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

**Cobertura de reglas de tiempo real y privacidad (E-08, 2026-12-25):**

| Regla | Estado | Evidencia |
|---|---|---|
| RN-29 | Parcial (E-08: base y datos minimizados) | `tests/Feature/Realtime/ChannelAuthorizationTest` y `SnapshotTest`: display token solo autoriza `tenant.{id}.queue` (y nunca `availability`/`barber`/`admin`), con revocación y aislamiento por tenant; `RealtimeAppointmentPayload`/`CustomerDisplayName` y el *snapshot* de fila exponen nombre de pila + inicial (`Juan P.`) y excluyen teléfono, `customer_id` y apellido completo. La gestión/auditoría de dispositivos y la UI de TV quedan en T-243, T-244 y T-245 (E-11) |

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
| ESC-01 Reserva Zero-Login exitosa | F1 | RF-08…11 | `tests/Feature/Booking/ZeroLoginBookingTest`, `tests/e2e/booking.spec.js` | Completado (API y E2E en E-06) |
| ESC-02 El *hold* bloquea la franja | F1 | RF-09 | `tests/Feature/Booking/SlotHoldTest` | Completado (E-04) |
| ESC-03 El *hold* expira a los 180 s | F1 | RF-09 | `tests/Feature/Booking/SlotHoldTest` | Completado (E-04) |
| ESC-04 Concurrencia sin overbooking | F1 | RF-11 | `tests/Integration/Booking/ConcurrentBookingTest`, `tests/Load/booking-race.php` (`docs/status/evidence/E-07/concurrency-race.json`) | Completado (E-04 en SQLite y E-07 en MySQL 8.4.3 + Redis reales: 50 simultáneas → 1×201, 49×409, 1 cita) |
| ESC-05 OTP inválido o vencido | F1 | RF-10 | `tests/Feature/Booking/OtpTest` | Completado (E-04) |
| ESC-06 Primer disponible | F1 | RF-12 | `tests/Unit/Domain/Scheduling/FirstAvailableSelectorTest` | Completado (E-04) |
| ESC-07 Aislamiento multi-tenant | F1 | RF-02 | `tests/Integration/Tenancy/TenantIsolationTest`, `tests/Feature/Booking/BookingPageTest` | Completado (E-02; página pública por dominio en E-06) |
| ESC-08 Cliente en Silla en un toque | F2 | RF-19 | `tests/Feature/Chair/StartServiceTest` | Pendiente |
| ESC-09 Cobro con comisión porcentual | F2 | RF-20, RF-29 | `tests/Feature/Chair/CompleteAndChargeTest` | Pendiente |
| ESC-10 Comisión fija por servicio | F2 | RF-29 | `tests/Unit/Domain/Billing/CommissionEngineTest` | Pendiente |
| ESC-11 Alquiler de silla en el cierre | F3 | RF-29, RF-32 | `tests/Unit/Domain/Billing/CashClosingCalculatorTest` | Pendiente |
| ESC-12 *Walk-in* insertado en un hueco | F2 | RF-23 | `tests/Unit/Domain/Queue/WalkInPlacerTest` | Pendiente |
| ESC-13 *Walk-in* sin hueco suficiente | F2 | RF-23 | `tests/Unit/Domain/Queue/WalkInPlacerTest` | Pendiente |
| ESC-14 Pantalla de TV en tiempo real | F2 | RF-24, RF-25, RF-27 | `tests/Realtime/TvBoardTest`, `tests/Feature/Realtime/{ChannelAuthorizationTest,SnapshotTest}`, `tests/Load/ws-latency.mjs` | Parcial (E-08 local: canal `queue`, display token y payloads minimizados con pruebas; la vista TV queda en T-245) |
| ESC-15 Bloqueo rápido de tiempo | F2 | RF-21 | `tests/Feature/Chair/QuickBlockTest` | Pendiente |
| ESC-16 Transacciones inmutables y reverso | F2 | RF-30 | `tests/Feature/Billing/ReversalTest` | Pendiente |
| ESC-17 Cierre de caja | F3 | RF-32 | `tests/Feature/Billing/CloseCashRegisterTest` | Pendiente |
| ESC-18 Cancelación por el cliente en ventana | F1 | RF-13 | `tests/Feature/Booking/CustomerCancelTest`, `tests/e2e/booking.spec.js` | Completado (API E-04 y UI E-06) |
| ESC-19 Rescate de hueco muerto | F3 | RF-34 | `tests/Feature/Rescue/GapOfferTest` | Pendiente |
| ESC-20 Límite del plan | F3 | RF-37 | `tests/Feature/Tenancy/PlanLimitsTest` | Pendiente |
| ESC-21 Reconexión y resincronización | F2 | RF-28 | `tests/Feature/Realtime/SnapshotTest`, `tests/Integration/Resilience/RedisDownTest`, `mobile/packages/fadespace_realtime/test/{realtime_client_test,realtime_polling_fallback_test}.dart` | Parcial (E-08 local: *snapshots* de agenda/fila/disponibilidad, reconexión y sondeo; integración en la app del barbero en T-222/T-228) |
| ESC-22 Permisos por rol | F1 | RF-03 | `tests/Feature/Auth/RolePermissionsTest` | Completado (E-02) |
| ESC-23 Límite de envíos de OTP | F1 | RF-10 | `tests/Feature/Booking/OtpTest` | Completado (E-04) |
| ESC-24 Transición de estado inválida | F1 | RF-15 | `tests/Unit/Domain/Scheduling/AppointmentStateMachineTest` | Completado (E-04) |
| ESC-25 Redis no disponible | F2 | RF-28, RNF-15 | `tests/Integration/Resilience/RedisDownTest`, `mobile/packages/fadespace_realtime/test/realtime_polling_fallback_test.dart` | Parcial (E-08 local: fallo de broadcast simulado, la cita persiste y no se revierte, sondeo cada 15 s y locking MySQL de E-07; falta E2E con Redis realmente caído en staging, T-344) |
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

### 7.6 Estado de E-06 (F1) al 2026-12-17

| Tarea | Estado | Evidencia principal | Pendiente |
|---|---|---|---|
| T-160 | `[x]` | `Application/Booking/{GetPublicBookingContext,PublicBookingContext}`, `Http/Controllers/Booking/*`, `resources/views/booking/layout.blade.php`, `resources/css/booking.css` (tokens propios en línea), `resources/js/booking/{api,errors,storage,format,config}.js`; `BookingPageTest` (7/95) | — |
| T-161 | `[x]` | `resources/views/booking/show.blade.php` y `resources/js/booking/booking-app.js`: servicio(s) → barbero/"Primer disponible" → fecha/franja → *hold* con cuenta regresiva Alpine; `booking.spec.js` | — |
| T-162 | `[x]` | Pantalla de datos, OTP y confirmación con `Idempotency-Key` por intento; `SLOT_TAKEN`/`HOLD_EXPIRED` conservan nombre, teléfono y consentimiento y permiten elegir otra franja; `booking.spec.js` | — |
| T-163 | `[x]` | `resources/views/booking/appointments.blade.php` y `resources/js/booking/appointments-app.js`: ver, cancelar y reprogramar; dispositivo recordado (`localStorage`) omite OTP; `booking.spec.js`, `BookingPageTest` | — |
| T-164 | `[~]` | `lighthouserc.cjs` + job `booking-web`: 3 corridas locales con 113.281 B (≤ 250.000) y TTI 1,42–1,57 s (≤ 3.000 ms), FCP 0,75 s, rendimiento/accesibilidad 100; `BookingPageTest` HTML crítico gzip ≤ 14 KB; `docs/ci.md` | Verificación en WebPageTest con dispositivo real y primer run remoto del job |
| T-165 | `[x]` | `tests/e2e/booking.spec.js`: 3/3 en Chromium móvil 360×800; reserva recurrente **2.079 ms** (≤ 15.000 ms) | — |

**Calidad ejecutada el 2026-12-17:** Pint limpio, PHPStan nivel 8 sin errores, `composer audit --locked` sin
avisos y Pest **211 pruebas / 1130 aserciones** en verde. Se actualizaron por avisos de seguridad
`guzzlehttp/guzzle` 8.8.1, `guzzlehttp/psr7` 3.7.0 y `symfony/*` 8.2.2. Playwright E2E **3/3** y Lighthouse CI
**3/3** en verde en local; job `booking-web` añadido a CI y `infra/github/branch-protection.json` actualizado
(pendiente aplicar la protección en remoto). Detalle en `docs/status/E-06-report.md`; T-164 permanece `[~]`
hasta la corrida WebPageTest en dispositivo real.

### 7.7 Estado de E-07 (F1) al 2026-12-19

| Tarea | Estado | Evidencia principal | Pendiente |
|---|---|---|---|
| T-170 | `[~]` | `docs/adr/ADR-009-deployment-hosting.md`; `compose.staging.yaml`; `infra/docker/{php,nginx}/**`; `infra/env/staging.env.example`; `infra/systemd/**`; `scripts/{deploy-staging,renew-tls,backup-mysql,restore-mysql,verify-backup-restore}.sh`; `docs/runbooks/{deployment-staging,backup-restore}.md`; `docker compose config --quiet` (local y staging) y `bash -n` de scripts; simulacro `verify-backup-restore.sh` en modo `native` (`backup-restore-drill.txt`: 104.807 B, 18 tablas, 3.847 filas, 0 discrepancias) y rechazo de copia alterada (`backup-tamper-check.txt`: SHA-256 FAILED, salida 1) | Construir y levantar el stack en un VPS real con Docker Engine/Compose, DNS y TLS Let's Encrypt, programar *timers* systemd, copia externa `rclone`, PITR con *binlog* y monitoreo/alertas; el daemon Docker no estaba disponible en local |
| T-171 | `[x]` | `backend/tests/Load/{seed-load-data.php,availability.js,confirmation.js,booking-race.php}`; `docs/status/evidence/E-07/{load-availability-summary,load-confirmation-summary,concurrency-race}.json`; 200 tenants × 22 franjas; disponibilidad p95 **84,93 ms** / p99 103,95 ms (1.000 iteraciones, 50 req/s, errores 0,1 %); confirmación p95 **413,79 ms** / p99 475,55 ms (20 VUs, 400 iteraciones, 0 errores); carrera 50-way 1×201/49×409 y 1 cita en BD | Medición equivalente en el *staging* público cuando exista (T-170); el error de 0,1 % fue un fallo transitorio de socket local de Windows, bajo el umbral < 1 % |
| T-172 | `[~]` | Verificación Gherkin F1: ESC-01/07 `tests/Feature/Booking/BookingPageTest`, `tests/Integration/Tenancy/TenantIsolationTest`, `tests/e2e/booking.spec.js`; ESC-02/03/05/06/23/24 `SlotHoldTest`, `OtpTest`, `FirstAvailableSelectorTest`, `AppointmentStateMachineTest`; ESC-04 `ConcurrentBookingTest` + `booking-race.php` sobre MySQL real; ESC-18 `CustomerCancelTest` + E2E; ESC-22 `RolePermissionsTest`; `composer quality` en verde (Pest **211 / 1130**) | Aprobación humana explícita de G3 (C-16); la verificación técnica está completa en local pero la puerta no se declara aprobada |

**Calidad ejecutada el 2026-12-19:** Pint limpio, PHPStan nivel 8 sin errores, `composer audit --locked` sin avisos y
Pest **211 pruebas / 1130 aserciones** en verde. `laravel/reverb` se actualizó de 1.13.0 a 1.15.0 por avisos de
seguridad. Hallazgos corregidos durante E-07: allowlist de serialización de clases de dominio en `config/cache.php`
para Redis (Laravel 13 devolvía `__PHP_Incomplete_Class` para `TenantRecord`), y `lockBarber()` como primera lectura
de la transacción en `ConfirmAppointment` (y orden equivalente en `CancelAppointment`, `MarkNoShow` y
`ExpirePendingAppointments`) para evitar el *snapshot* de InnoDB REPEATABLE READ que permitió 8 confirmaciones
simultáneas sobre una misma franja antes del arreglo. Detalle en `docs/status/E-07-report.md`.

### 7.8 Estado de E-08 (F2) al 2026-12-25

| Tarea | Estado | Evidencia principal | Pendiente |
|---|---|---|---|
| T-201 | `[x]` | `config/reverb.php` (`REVERB_ALLOWED_ORIGINS`); servicio `reverb` con healthcheck `/up` y proxy `/app/` en `compose.yaml`, `compose.staging.yaml`, `infra/docker/nginx/{default.conf,templates/staging.conf.template}`; `infra/docker/php/Dockerfile` con `libev-dev` + `pecl install redis ev`; `infra/supervisor/{supervisord.conf,reverb.conf,README.md}`; `scripts/deploy-staging.sh` con `REVERB_APP_ID/KEY/SECRET` obligatorios y `REVERB_REPLICAS`; `docs/runbooks/{deployment-staging,realtime-monitoring}.md`; `docs/status/evidence/E-08/infra-validation.txt` (Compose local/staging, `bash -n`, `node --check`, `nginx -t`); 5 nodos Reverb con Redis Pub/Sub en `ws-latency-1000.json` | `docker build`/`compose up`, despliegue en VPS y ejecución real de Supervisor (sin daemon Docker ni VPS en local; T-170) |
| T-202 | `[x]` | `routes/channels.php`, `Tenancy/TenantChannelAuthorizer`, `Infrastructure/Realtime/RealtimeChannels`: `tenant.{id}.admin`, `tenant.{id}.barber.{id}`, `tenant.{id}.queue` y `tenant.{id}.availability.{id}` con pertenencia, rol y estado activo; `tests/Feature/Realtime/ChannelAuthorizationTest` (12 pruebas, canales inválidos y tokens ajenos) | — |
| T-203 | `[x]` | 8 clases en `Infrastructure/Realtime/Broadcasts/*` (`ShouldBroadcastNow` + `ShouldDispatchAfterCommit`, incluido `AppointmentRescheduled`), `RealtimeBroadcaster`, `RealtimePayload`, `RealtimeAppointmentPayload`, `CustomerDisplayName`, `RealtimeServiceProvider`; sobre `{version, emitted_at, tenant_id, data}` con `afterCommit` y datos minimizados; `tests/Feature/Realtime/BroadcastDeliveryTest` (10 pruebas, incluido fallo de negocio sin emisión) | — |
| T-204 | `[x]` | `ResolveRealtimePrincipal` (`realtime.principal`), `DisplayDevice`, migración `display_devices`, `DisplayDeviceTokens` (SHA-256, revocación, `last_used_at`), `DisplayPrincipal`, comando `realtime:display-token`; cliente Sanctum con `customer:booking` no anonimizado; `ChannelAuthorizationTest` y `SnapshotTest` | Gestión UI/auditoría de dispositivos en T-243/T-244 (E-11) |
| T-205 | `[x]` | `GET /api/v1/realtime/snapshots/barber/{barber}/agenda`, `.../queue`, `.../availability` en `Http/Controllers/Api/V1/Realtime/*` con `RealtimePayload::envelope` y permisos de `TenantChannelAuthorizer`; fila ordenada silla → *walk-ins* → citas y datos minimizados; `tests/Feature/Realtime/SnapshotTest` (6 pruebas) | Integración en la app del barbero en T-222/T-228 |
| T-206 | `[x]` | `Console/Commands/RealtimeProbeCommand.php` (`realtime:probe`), `Infrastructure/Realtime/RealtimeProbe`, `RealtimeLatencyMonitor` (`received_at - emitted_at`, p50/p95/umbral estricto < 200 ms), `RealtimeEvent.emittedAt`, `tool/latency_probe.dart --max-p95=200`; `ProbeCommandTest` (2), `realtime_latency_monitor_test.dart`, `BroadcastDeliveryTest`; sonda local: 40/40 eventos, p50 **5,043 ms**, p95 **19,293 ms** (`docs/status/evidence/E-08/latency-probe.json`) | Medición en staging público y dispositivo real (T-008 `[~]`, T-170) |
| T-207 | `[x]` | `backend/tests/Load/ws-latency.mjs` (Node ≥ 22 sin dependencias) y `ws-latency.js` (k6); API HTTP firmada HMAC-SHA256; entrega ≥ 99 % y salida 2 si falla; corrida local Windows con 5 nodos Reverb/Redis: **1.000/1.000 conexiones, 10.000/10.000 entregas (100 %), p50 18 ms, p95 42 ms, p99 52 ms** (`docs/status/evidence/E-08/ws-latency-1000.json`); `ws-latency.js` solo `node --check` | Medición en staging público (T-170); ejecutar la variante k6 en un entorno con k6 instalado; en Windows cada proceso Reverb limita a ~253 conexiones por `stream_select` (en Linux la imagen usa `ext-ev`) |
| T-208 | `[x]` | `RealtimeBroadcaster` captura `Throwable`, registra `realtime.broadcast_failed` y devuelve `false` sin revertir la operación; `RealtimePollingFallback` (sondeo inmediato y cada 15 s sin conexión, se detiene al conectar, sin solapamientos); `tests/Integration/Resilience/RedisDownTest` (cita persistida/auditada con broadcast caído, reintento 409, *snapshot* disponible; 2 pruebas) y `realtime_polling_fallback_test.dart`; locking MySQL de E-07 (`concurrency-race.json`) | Prueba E2E con Redis realmente caído en staging (T-344) |

**Calidad ejecutada el 2026-12-25:** Pint limpio, PHPStan nivel 8 sin errores, `composer audit --locked` sin avisos
y Pest **243 pruebas / 1487 aserciones** en verde; subconjunto Realtime + Resilience: **32 pruebas / 357
aserciones** (`docs/status/evidence/E-08/realtime-backend-tests.txt`). Paquete `fadespace_realtime`:
`flutter analyze` sin avisos y **16 pruebas** en verde (`mobile-tests.txt`). Por avisos de seguridad del
2026-12-22/25 se actualizaron `league/commonmark` 2.10.12 → 2.11.5 y `predis/predis` 3.8.1 → 3.8.2. Evidencia
de carga y latencia: `ws-latency-1000.json` y `latency-probe.json`; validación de infraestructura:
`infra-validation.txt`. Detalle, hallazgos y límites en `docs/status/E-08-report.md`.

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
| 1.8 | 2026-12-17 | **E-06 cerrada con T-164 parcial:** T-160…T-163 y T-165 en `[x]`, T-164 en `[~]`; RF-08…RF-13, RNF-06/RNF-13, C-10/C-13 y ESC-01/07/18 actualizados; nueva §7.6 con evidencia (Lighthouse CI 113.281 B / TTI ≤ 1,57 s; Playwright 3/3 y reserva recurrente 2.079 ms; Pest 211 pruebas / 1130 aserciones); WebPageTest real pendiente | Diego Alejandro Zamora Gallego |
| 1.9 | 2026-12-19 | **E-07 con T-171 completada y T-170/T-172 parciales:** T-170 en `[~]` (ADR-009, Compose staging, TLS, respaldo/restauración y runbooks validados en local; VPS staging real pendiente), T-171 en `[x]` (k6 disponibilidad p95 84,93 ms y confirmación p95 413,79 ms; carrera 50-way MySQL/Redis real 1×201/49×409, 1 cita), T-172 en `[~]` (verificación Gherkin F1 completa; G3 pendiente de aprobación humana); C-04/C-05/C-15/C-16/C-17, RNF-02/RNF-05/RNF-17 y ESC-04 actualizados; nueva §7.7 con evidencia | Diego Alejandro Zamora Gallego |
| 2.0 | 2026-12-25 | **E-08 implementada en local:** T-201…T-208 en `[x]` (Reverb + escalado Redis + Supervisor, canales tenant-scoped, 8 *broadcasts* `afterCommit` versionados, display token y autorización de canales, *snapshots*, monitor sintético p95 19,293 ms, carga 1.000 conexiones p95 42 ms, degradación segura con sondeo 15 s); C-03/C-04/C-09/C-17, RF-27/RF-28, RNF-01/RNF-02/RNF-12/RNF-13/RNF-15/RNF-18, RN-29 y ESC-14/21/25 actualizados; nueva cobertura RN-29 y §7.8 con evidencia; `composer quality` con Pest 243/1487 y `fadespace_realtime` 16 pruebas; límites y pendientes en `docs/status/E-08-report.md` | Diego Alejandro Zamora Gallego |
| 2.1 | 2026-12-27 | **Revisión de consistencia:** enlace a `05-decisiones-y-pendientes.md`; RNF-03 y RF-11 reflejan la validación 50-way sobre MySQL 8.4.3/Redis de E-07 (1×201/49×409/1 cita) y la ruta real `tests/Integration/Booking/ConcurrentBookingTest`; RF-25 y RN-29 aclaran la base de `display_devices` ya implementada en E-08 (T-204) y lo pendiente en T-243/T-244/T-245; C-17 y RNF-13 registran las actualizaciones de seguridad del 2026-12-27 (`nesbot/carbon` 3.17.0, `symfony/translation` 8.2.2; `composer audit` limpio, Pest 243/1487) y el primer *run* remoto pendiente | Diego Alejandro Zamora Gallego |
