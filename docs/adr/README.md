# Registro de decisiones de arquitectura (ADR)

**Proyecto:** FadeSpace
**Autor:** Diego Alejandro Zamora Gallego
**Convención:** `ADR-NNN-titulo-en-ingles.md`; contenido en español; un ADR por decisión.
**Regla (C-17):** toda dependencia nueva y toda decisión técnica estructural exige un ADR. Un ADR aceptado no se reescribe: se reemplaza por otro que lo supersede.

## Estados

| Estado | Significado |
|---|---|
| `Propuesto` | Escrito y argumentado; pendiente de ratificación humana en G1/G2. |
| `Aceptado` | Ratificado; se aplica en el código. |
| `Aceptado (sujeto a ratificación en G3)` | Decisión técnica aplicada para no bloquear la épica; la ratificación humana formal corresponde a la puerta G3 (F1). |
| `Reemplazado por ADR-NNN` | Vigente solo como historia. |

## Índice

| ADR | Decisión | Fase | Estado |
|---|---|---|---|
| [ADR-001](ADR-001-multi-tenant-strategy.md) | Multi-tenant por esquema compartido + `tenant_id` + `TenantScope` global *fail-closed* | F0 | Aceptado |
| [ADR-002](ADR-002-authentication.md) | Autenticación con Sanctum: tokens de personal, token de cliente con *ability* limitada y *display token* de TV | F0 | Aceptado |
| [ADR-003](ADR-003-booking-locking.md) | *Hold* atómico en Redis + mutex MySQL por barbero con revalidación de traslapes | F0 | Aceptado |
| [ADR-004](ADR-004-realtime-client.md) | Cliente WebSocket propio sobre `web_socket_channel` (protocolo Pusher) en `fadespace_realtime` | F0 (*spike* T-008) | Aceptado |
| [ADR-005](ADR-005-client-booking-frontend.md) | Página de reserva liviana server-rendered como entrada; el cliente no usa Flutter (solo la app del barbero) | F0 (*spike* T-009) | Aceptado (ratificado 2026-11-14; aplicado 2026-11-17; CC-03 2026-11-23) |
| [ADR-006](ADR-006-otp-provider.md) | OTP por SMS con Twilio en F1 detrás de `OtpChannel`; WhatsApp Cloud API en F3 | F0 | Aceptado en G2 (2026-11-17) |
| [ADR-007](ADR-007-flutter-state-navigation.md) | Riverpod 3 + `go_router` 18 con `StatefulShellRoute` | F0 | Aceptado |
| [ADR-009](ADR-009-deployment-hosting.md) | Despliegue y hosting: VPS Linux con Docker Compose, Nginx TLS (Let's Encrypt) y respaldos MySQL verificables | F1 (E-07) | Aceptado (sujeto a ratificación en G3) |
| [ADR-010](ADR-010-toolchain-baseline.md) | Línea base de toolchain: PHP 8.4, Laravel 13, Pest 5, Larastan 3, Flutter 3.50, Melos 8 | F0 | Aceptado |
| [ADR-011](ADR-011-livewire-dashboard.md) | Dashboard administrativo con Livewire 4 + Alpine sobre la sesión web del ADR-002 y los casos de uso existentes | F1 (E-05) | Aceptado (sujeto a ratificación en G3) |

## Evidencia de los *spikes*

| *Spike* | Evidencia | Resumen |
|---|---|---|
| T-008 (latencia Reverb) | [`spikes/t008/latency-40.json`](../../spikes/t008/latency-40.json), [`spikes/t008/emit-40.log`](../../spikes/t008/emit-40.log) | 40/40 eventos; p50 **17,808 ms**, p95 **18,820 ms**, máx. 31,773 ms (loopback, `127.0.0.1`) |
| T-009 (peso y TTI) | [`spikes/t009/size.json`](../../spikes/t009/size.json), [`spikes/t009/lighthouse-3g.json`](../../spikes/t009/lighthouse-3g.json) | Primera carga real **2,32 MB** (CanvasKit desde CDN) > presupuesto de 2 MB; FCP 4,67 s; sin elemento LCP medible |

## Pendientes conocidos (2026-12-27)

El registro único de decisiones humanas y pendientes técnicos es
[`../05-decisiones-y-pendientes.md`](../05-decisiones-y-pendientes.md). En lo que afecta a ADR:

- **ADR-005** aplicado el 2026-11-17 al cerrar G2 (`02-plan.md` §1/§4/§7/§9/§10/§11/§12 enmendado); **CC-03
  (2026-11-23):** el cliente no usa Flutter, se elimina `apps/client_pwa` y Flutter queda solo para la app del barbero.
- **ADR-006** aceptado en G2 (2026-11-17) con OQ-03 resuelta; `LogOtpChannel` y `SmsOtpChannel` implementados
  (T-137/T-138). La cuenta Twilio, el registro del *sender* en Colombia, los costos y el envío real de OTP en
  *staging* quedan pendientes de **D-04** / **P-15**. Ver la nota de vigencia en el propio ADR.
- **ADR-008** (pasarela de pagos) no está escrito; debe decidirse e implementarse antes de T-331 (**D-08**).
- **ADR-009** (despliegue y hosting, 2026-12-19) y **ADR-011** (dashboard Livewire, 2026-12-15): aplicados en el
  repositorio y validados en local; su **ratificación humana en G3** (D-01) y el despliegue público en *staging* con
  TLS, respaldos programados y monitoreo (D-02/D-03/D-04, T-170) siguen pendientes.
- **Límites de E-08:** la gestión/auditoría de *display devices* y la Pantalla de TV quedan en E-11
  (T-243/T-244/T-245); el consumo de *snapshots*, reconexión y *fallback* en la app del barbero, en E-10
  (T-222/T-228).
