# Informe de cierre — E-06 «Página de reserva del cliente (Zero-Login, Blade/Alpine)»

**Épica:** E-06 · **Fase:** F1 — MVP Core
**Fecha de cierre:** 2026-12-17
**Autor:** Diego Alejandro Zamora Gallego
**Alcance:** T-160 … T-165 de `docs/03-tasks.md`
**Estado:** E-06 cerrada con **T-164 parcial**: presupuesto automatizado y E2E en verde en local; la verificación en WebPageTest con dispositivo real queda pendiente

---

## 1. Resumen ejecutivo

| Estado | Tareas |
|---|---|
| Completadas y verificadas | **5** — T-160, T-161, T-162, T-163, T-165 |
| Con evidencia parcial | **1** — T-164 (Lighthouse CI local y job en CI; WebPageTest real pendiente) |

E-06 entrega el embudo público de reserva del cliente sobre la API de E-04 y la base Blade/Alpine de ADR-005:

- página Blade/Alpine con tenant resuelto por dominio, tema con tokens CSS propios desde la paleta de marca,
  layout mobile-first y configuración embebida escapada;
- cliente de API con `Idempotency-Key` por intento y traducción de errores de dominio a mensajes en `es-CO`;
- flujo server-rendered servicio(s) → barbero / "Primer disponible" → fecha y franja → *hold* con cuenta
  regresiva Alpine → datos, OTP y confirmación;
- conservación de nombre, teléfono y consentimiento ante `SLOT_TAKEN`, `HOLD_EXPIRED` y conflictos equivalentes,
  con retorno a elegir franja;
- "Mi cita" para ver, cancelar y reprogramar, con dispositivo recordado que omite OTP;
- presupuesto de primera carga ≤ 250 KB y TTI ≤ 3 s en 3G rápida automatizado con Lighthouse CI, y E2E
  Playwright sobre Chromium móvil con reserva recurrente ≤ 15 s.

**Verificación ejecutada:** `composer quality` en verde con Pint limpio, PHPStan nivel 8 sin errores,
`composer audit --locked` sin avisos y Pest **211 pruebas / 1130 aserciones**. La base al cerrar E-05 era
**204 pruebas / 1035 aserciones**; E-06 añade **7 pruebas y 95 aserciones** (`BookingPageTest`). Además:

- Playwright E2E: **3/3** pruebas en Chromium móvil 360×800; reserva recurrente medida en **2.079 ms** (≤ 15 s).
- Lighthouse CI: **3/3** corridas en verde con **113.281 B** de peso total (≤ 250.000 B) y **TTI 1,42–1,57 s**
  (≤ 3 s) en 3G rápida simulada; rendimiento y accesibilidad **100**.

**Dependencias nuevas:** `alpinejs ^3.17.6` (prescrita por ADR-005/ADR-011), `@playwright/test ^1.66.0` y
`@lhci/cli ^0.17.0` como `devDependencies`. No se requirió ADR nuevo. Por avisos de seguridad publicados el
2026-12-16/17 se actualizaron `guzzlehttp/guzzle` a **8.8.1**, `guzzlehttp/psr7` a **3.7.0** y los paquetes
`symfony/*` afectados a **8.2.2**; la auditoría quedó sin avisos.

---

## 2. Detalle por tarea

### T-160 — Vistas Blade/Alpine, tema, tenant y cliente de API ✅

- `Application/Booking/GetPublicBookingContext` arma un `PublicBookingContext` de solo lectura por tenant:
  nombre comercial, dominio, zona horaria, moneda, idioma, iniciales, `today`/`max_date` según antelación máxima,
  TTL del *hold*, marca con colores de texto `on_primary`/`on_secondary` calculados por luminancia para
  contraste AA, catálogo de servicios activos y barberos activos, con formato de moneda (`COP` sin decimales,
  otras monedas con dos). Un tenant ausente produce `TENANT_NOT_FOUND` (`404`).
- `Http/Controllers/Booking/{BookingPageController,MyAppointmentController}` renderizan las vistas; ambas rutas
  viven dentro del grupo `tenant` + `tenant.active` de `routes/web.php`.
- `resources/views/booking/layout.blade.php`: `<html lang="es-CO">`, viewport, `theme-color`, descripción, enlace
  "Saltar al contenido", cabecera con iniciales y navegación Reservar/Mi cita, footer, JSON de configuración
  embebido con `JSON_HEX_TAG`/afines y entrada Vite `resources/js/booking.js`. El CSS propio
  (`resources/css/booking.css`) se minifica e incrusta en línea con los tokens `--fs-*` derivados de la marca;
  no hay hoja de estilos bloqueante, CDN ni Livewire en estas vistas.
- `resources/js/booking.js` registra los componentes Alpine `bookingApp` y `myAppointmentsApp`.
  `resources/js/booking/api.js` centraliza las llamadas a `/api/v1/public/*`, crea `Idempotency-Key` con 16 bytes
  aleatorios (`bk_` + 32 hex, ≤ 64 caracteres) y lanza `ApiError` con el sobre `{code,message,details}`.
  `errors.js` traduce códigos de dominio y errores de validación a mensajes en español; `storage.js` gestiona
  `localStorage`/`sessionStorage` con degradación segura si el almacenamiento está bloqueado.

### T-161 — Flujo de reserva, disponibilidad y *hold* con cuenta regresiva ✅

- `resources/views/booking/show.blade.php` renderiza en servidor servicios, barberos y los pasos del embudo
  (servicio(s) → barbero/"Primer disponible" → fecha/franja → datos → OTP → confirmación). La selección de
  servicios permite elegir varios, muestra total y duración, y exige al menos uno.
- La elección de barbero admite uno concreto o **"Primer disponible"** (`barber_id` nulo). La fecha usa los
  límites `today`/`max_date` del tenant y consulta `GET /api/v1/public/availability`; las respuestas obsoletas de
  disponibilidad se descartan con un token creciente de petición.
- Al elegir una franja se crea el *hold* (`POST /api/v1/public/holds`) con el id de sesión de reserva
  (`sessionStorage`, 16–64 caracteres) y se muestra una **cuenta regresiva Alpine** basada en `expires_at`. La
  expiración, el cambio de franja o volver atrás liberan el *hold* (`DELETE`) y el vencimiento conserva los datos
  del formulario en memoria. Los conflictos de *hold*/franja recargan la disponibilidad.

### T-162 — Datos, OTP, confirmación y conflictos conservando datos ✅

- El paso de datos valida nombre, teléfono y consentimiento (más *opt-in* opcional de WhatsApp). Si el teléfono
  coincide con un dispositivo recordado vigente, se omite OTP y se confirma con el token guardado; si no, se
  solicita OTP (`POST /api/v1/public/otp/request`) y se verifica con un código de 6 dígitos
  (`POST /api/v1/public/otp/verify`), guardando la sesión de cliente en `localStorage`.
- La confirmación (`POST /api/v1/public/appointments`) envía `Idempotency-Key` única por intento; la clave se
  renueva al cambiar de *hold*/franja, tras un conflicto, al expirar el *hold* o al confirmar. Una sesión caducada
  o no autorizada limpia el token recordado y vuelve al paso de datos.
- `SLOT_TAKEN`, `SLOT_HELD`, `HOLD_EXPIRED`, `HOLD_MISMATCH`, `HOLD_NOT_FOUND` y el vencimiento de la cuenta
  regresiva detienen el temporizador, limpian el *hold* y muestran el error con la acción "Elegir otra franja";
  nombre, teléfono, consentimiento y *opt-in* se conservan y el cliente puede crear un nuevo *hold* y confirmar.
  La confirmación muestra referencia, fecha/hora local, servicios y barbero, con accesos a "Mi cita" y nueva reserva.

### T-163 — "Mi cita": ver, cancelar y reprogramar; dispositivo recordado ✅

- `resources/views/booking/appointments.blade.php` y `resources/js/booking/appointments-app.js` muestran la
  tarjeta de autenticación por OTP cuando no hay sesión, o directamente la lista de citas si el dispositivo está
  recordado (token vigente en `localStorage` `fadespace.customer.session.v1`, sin pedir OTP).
- Cada cita activa muestra estado en español, servicios, fecha/hora local y barbero, con acciones para
  reprogramar (eligiendo fecha y nueva franja desde la disponibilidad del barbero) y cancelar con motivo
  opcional. Las respuestas actualizan la cita en la lista, los errores de ventana/estado se muestran en el panel
  y "Cerrar sesión" elimina el dispositivo recordado. Las peticiones de disponibilidad de reprogramación usan
  tokens monotonos para ignorar respuestas obsoletas al cerrar el panel o cerrar sesión.

### T-164 — Presupuesto ≤ 250 KB / TTI ≤ 3 s con Lighthouse CI y WebPageTest `[~]`

- **Automatizado:** `lighthouserc.cjs` mide `/reservar` sobre el servidor E2E aislado con 3 corridas, viewport
  móvil 360×800 y 3G rápida simulada (`rttMs 150`, `throughputKbps 1600`, `cpuSlowdownMultiplier 4`). Las
  aserciones fallan si `total-byte-weight > 250000` o `interactive > 3000`. El job `booking-web` de CI ejecuta
  build Vite, Playwright y Lighthouse.
- **Medido en local (3 corridas):**

  | Corrida | Rendimiento | Accesibilidad | TTI | Peso total | FCP | CLS |
  |---|---|---:|---:|---:|---:|---:|
  | 1 | 100 | 100 | 1.417 ms | 113.281 B | 755 ms | 0 |
  | 2 | 100 | 100 | 1.566 ms | 113.281 B | 754 ms | 0 |
  | 3 | 100 | 100 | 1.420 ms | 113.281 B | 755 ms | 0 |

  La carga consta solo del documento `/reservar` (32.940 B de recurso, ≈6,8 KB comprimido gzip), el módulo
  `booking-<hash>.js` (78.857 B de recurso, ≈26 KB gzip) y el favicon; sin CSS externo, fuentes remotas ni CDNs.
- **HTML crítico:** `BookingPageTest` exige HTML en línea ≤ 14 KB **comprimido gzip** (interpretación del
  presupuesto de primer RTT de TCP) y además ≤ 40 KB crudo; el documento crudo medido ronda 29–33 KB.
- **Pendiente honesto:** la corrida en **WebPageTest con dispositivo real** no se pudo ejecutar en local sin
  cuenta/credenciales del servicio externo; por eso T-164 queda `[~]` y RNF-06 en estado parcial.

### T-165 — E2E Playwright de reserva completa en ≤ 15 s ✅

- `playwright.config.js` y `tests/e2e/booking.spec.js` usan Chromium móvil 360×800 con `isMobile`/`hasTouch`,
  servidor aislado `scripts/e2e-server.mjs` (SQLite propio `database/e2e.sqlite`, `migrate:fresh --seed`, caché y
  sesión de archivo, `BOOKING_OTP_DEBUG=true`, puerto 8123) y mapeo de `demo.fadespace.test` a `127.0.0.1` con
  `--host-resolver-rules` (sin modificar `hosts`).
- Escenarios cubiertos (3/3 en verde, 18,5 s en total):
  1. **Cliente recurrente:** dispositivo recordado, reserva completa por la UI hasta confirmación y navegación a
     "Mi cita"; tiempo medido **2.079 ms** (límite 15.000 ms).
  2. **Cliente nuevo:** reserva con OTP, listado en "Mi cita", reprogramación y cancelación con refresco de
     estado/acciones.
  3. **Conflictos:** respuestas simuladas `SLOT_TAKEN` y `HOLD_EXPIRED` conservan nombre, teléfono y
     consentimiento al elegir otra franja y vuelven a crear *hold*.

---

## 3. Arquitectura y decisiones aplicadas

- **ADR-005 respetado:** Blade + Alpine + CSS propio, sin framework de UI ni CDN; JS en módulo ES con hash
  inmutable de Vite y CSS crítico en línea. La API pública de §8.9 sigue siendo la única fuente de reglas de
  negocio; el cliente solo orquesta estado y presenta errores.
- **Tenant *fail-closed*:** `/reservar` y `/mi-cita` pasan por `tenant` + `tenant.active`; el contexto y la API
  se resuelven por `Host`, nunca por parámetros del cliente. La suite verifica aislamiento de catálogo/marca
  entre dos dominios y respuestas `404`/`403` para dominio desconocido/suspendido.
- **Contexto Blade de solo lectura:** `GetPublicBookingContext` reutiliza los puertos de catálogo, personal,
  tenancy, política de reserva y reloj; no duplica validaciones. Los colores de texto sobre marca se calculan por
  luminancia para preservar contraste AA.
- **Interacción y resiliencia:** `bookingApp` y `myAppointmentsApp` concentran el estado Alpine; el cliente API
  normaliza errores de dominio, las carreras de disponibilidad se resuelven con tokens de petición y el
  vencimiento del *hold* o un conflicto vuelven al paso de franja sin perder los datos.
- **Idempotencia y sesión:** una `Idempotency-Key` por intento de confirmación; token de cliente y datos del
  cliente en `localStorage` con expiración comprobada; id de sesión de reserva en `sessionStorage`. Todo acceso a
  almacenamiento tolera modo privado/bloqueado.
- **Pruebas y presupuesto:** Pest cubre renderizado, escape, tema, aislamiento y tamaño; Playwright cubre los
  flujos reales de navegador; Lighthouse CI fija los presupuestos numéricos de RNF-06.

---

## 4. Rutas añadidas

| Método | Ruta | Propósito |
|---|---|---|
| `GET` | `/reservar` | Página pública de reserva (servicio → barbero/"Primer disponible" → fecha/franja → *hold* → datos/OTP → confirmación) |
| `GET` | `/mi-cita` | "Mi cita": consulta, cancelación y reprogramación con dispositivo recordado u OTP |

Ambas resuelven el tenant por `Host` y exigen tenant activo; la ruta `/` y el panel administrativo no cambian.

---

## 5. Verificación ejecutada

```text
composer quality
  pint --test                       → passed
  phpstan analyse (nivel 8)         → passed, errors: 0
  composer audit --locked           → sin avisos de seguridad
  php artisan test --compact        → 211 pruebas / 1130 aserciones, todas en verde
```

Suites nuevas:

```text
tests/Feature/Booking/BookingPageTest.php    7 pruebas / 95 aserciones
tests/e2e/booking.spec.js                    3 pruebas Playwright
```

```text
npm run test:e2e
  ✓ cliente recurrente completa la reserva en 15 s o menos         (4,1 s; reserva medida 2.079 ms)
  ✓ cliente nuevo reserva con OTP y luego reprograma y cancela     (5,7 s)
  ✓ SLOT_TAKEN y HOLD_EXPIRED conservan los datos                  (4,7 s)
  3 passed (18,5 s)

npm run lighthouse
  Running Lighthouse 3 time(s) on http://demo.fadespace.test:8123/reservar
  All results processed — aserciones total-byte-weight ≤ 250000 e interactive ≤ 3000 en verde
```

Entorno local: PHP 8.4.12, Composer 2, Node 24/npm 11, `@playwright/test` 1.66.0, `@lhci/cli` 0.17.0 y
`alpinejs` 3.17.6. En Windows se exportó `PHP_BINARY` al binario de PHP 8.4 para el servidor E2E y Lighthouse.

### Dependencias y seguridad

`composer audit` detectó el 2026-12-17 avisos nuevos en `guzzlehttp/guzzle` (< 8.8.1) y `symfony/*`
(< 8.2.2). Se actualizaron `guzzlehttp/guzzle` **8.8.1**, `guzzlehttp/psr7` **3.7.0**, `symfony/error-handler`,
`http-foundation`, `http-kernel`, `mailer`, `mime` y `routing` **8.2.2**; la auditoría quedó sin avisos y la suite
siguió en verde. `laravel/framework` permanece en **13.47.0**.

---

## 6. Hallazgos y ajustes relevantes

1. **CSS propio sin hoja bloqueante.** El layout incrusta `booking.css` minificado en lugar de emitir un
   `<link rel="stylesheet">`; el test de página prohíbe hojas externas, Livewire y CDNs. El presupuesto de 14 KB
   se verificó sobre gzip (primer RTT de TCP) y se añadió un tope crudo de 40 KB.
2. **Contraste de marca.** Los colores de texto sobre marca se derivan por luminancia en servidor y se prueban
   con una marca clara (`#FFD400` → texto negro) y una oscura (`#0F5132` → texto blanco).
3. **Carreras de disponibilidad.** Cambiar de fecha/barbero o cerrar el panel de reprogramación podía dejar una
   respuesta anterior pisando la lista actual. Se corrigió con tokens crecientes en `booking-app.js` y
   `appointments-app.js`.
4. **Conservación de datos ante conflictos.** Los códigos de conflicto y el vencimiento del *hold* limpian solo
   el *hold* y la idempotencia; el formulario permanece intacto y "Elegir otra franja" recarga disponibilidad.
   El E2E 3 verifica explícitamente nombre, teléfono y consentimiento tras ambos errores.
5. **Aislamiento del servidor de navegador.** El servidor E2E usa SQLite propio y router `server.php` con
   `cwd` en `public`; Playwright y Lighthouse resuelven `demo.fadespace.test` con `--host-resolver-rules`
   (en Lighthouse el valor va entre comillas dentro de `chromeFlags` para que Lighthouse lo parsee completo).
6. **Pruebas sin build en CI backend.** `BookingPageTest` usa `withoutVite()` porque `public/build` está
   ignorado; el job `booking-web` compila antes de Playwright/Lighthouse.
7. **Avisos de seguridad del día.** La actualización de Guzzle/Symfony fue necesaria para mantener
   `composer quality` en verde; se verificó que no cambió el contrato de la reserva (Pest/E2E/Lighthouse).

---

## 7. Límites y pendientes explícitos

| Elemento | Estado | Dónde se cierra |
|---|---|---|
| Verificación en WebPageTest con dispositivo real (T-164) | Lighthouse CI local y en CI cubren el presupuesto; falta servicio/dispositivo real | T-164 (`[~]`) cuando haya credenciales WebPageTest |
| Primer run remoto del job `booking-web` y aplicación de protección con 4 checks | Job y JSON versionados; `main` remota conserva los 3 checks de T-100 hasta reaplicar el script | Primer push/PR y `apply-branch-protection.ps1` |
| Checklist visual/WCAG 2.1 AA manual en 360 px y dispositivos reales | Automatizado: Lighthouse accesibilidad 100, semántica y foco; falta revisión manual | T-343 |
| Proveedor SMS real para OTP | Canal `log` + `debug_code` en E2E; interfaz OTP real funcionando en UI | ADR-006 / T-137 |
| *Hold* con Redis/MySQL reales y prueba de concurrencia con procesos | Se mantiene el respaldo SQLite/caché de E-04 | T-141 / T-171 |

---

## 8. Inventario de archivos principales

```text
backend/
  app/Application/Booking/{GetPublicBookingContext,PublicBookingContext}.php
  app/Http/Controllers/Booking/{BookingPageController,MyAppointmentController}.php
  resources/views/booking/{layout,show,appointments}.blade.php
  resources/css/booking.css
  resources/js/booking.js
  resources/js/booking/{api,appointments-app,booking-app,config,errors,format,storage}.js
  routes/web.php · vite.config.js · package.json · package-lock.json · .gitignore
  lighthouserc.cjs · playwright.config.js · scripts/e2e-server.mjs
  tests/Feature/Booking/BookingPageTest.php
  tests/e2e/booking.spec.js
  composer.lock   (Guzzle 8.8.1, PSR-7 3.7.0, Symfony 8.2.2; Laravel 13.47.0)
.github/workflows/ci.yml
infra/github/branch-protection.json
docs/
  01-spec.md (§8.11, CC-07) · 03-tasks.md · 04-traceability.md · ci.md
  status/E-06-report.md
```

---

## 9. Control de cambios del informe

| Versión | Fecha | Cambio |
|---|---|---|
| 1.0 | 2026-12-17 | Informe inicial de cierre de E-06: T-160…T-163 y T-165 completadas; T-164 parcial por WebPageTest real pendiente; rutas `/reservar` y `/mi-cita`, verificación local (Pest 211/1130; Playwright 3/3 con reserva recurrente 2.079 ms; Lighthouse CI 113.281 B / TTI ≤ 1,57 s), actualización de seguridad y límites explícitos. |
