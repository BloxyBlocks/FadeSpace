# Informe de cierre — E-07 «Release F1»

**Épica:** E-07 · **Fase:** F1 — MVP Core  
**Fecha:** 2026-12-19  
**Autor:** Diego Alejandro Zamora Gallego  
**Alcance:** T-170, T-171 y T-172 de `docs/03-tasks.md`  
**Estado:** E-07 con **T-171 completada en local** y **T-170/T-172 parciales**: ADR-009, despliegue/TLS, respaldo/restauración y verificación Gherkin F1 implementados y validados en local; el despliegue público en un VPS de *staging* y la aprobación humana de G3 quedan pendientes

---

## 1. Resumen ejecutivo

| Estado | Tareas |
|---|---|
| Completadas | **1** — T-171 (pruebas de carga F1 y carrera 50-way sobre MySQL 8.4/Redis reales en local) |
| Con evidencia parcial | **2** — T-170 (artefactos de ADR-009, despliegue, TLS y respaldo/restauración validados en local; falta VPS real) y T-172 (verificación Gherkin F1 completa; G3 pendiente de aprobación humana por C-16) |

E-07 prepara el lanzamiento de F1 con tres entregables:

- **ADR-009 y operación:** VPS Linux por entorno con Docker Engine + Compose v2, imágenes multi-etapa PHP-FPM/Nginx,
  MySQL 8.4 y Redis 7 solo en red interna, TLS Let's Encrypt por *webroot*, respaldo diario de MySQL con `.sha256`,
  retención de 30 días y copia externa opcional con `rclone`, simulacro de restauración automatizado y runbooks.
- **Rendimiento y cero overbooking:** pruebas k6 contra MySQL 8.4.3 y Redis reales (no SQLite): disponibilidad
  pública p95 **84,93 ms** (< 300 ms) y confirmación p95 **413,79 ms** (< 600 ms); carrera de 50 confirmaciones
  simultáneas sobre la misma franja con **1 × 201, 49 × 409 y 1 cita** en base de datos.
- **Verificación F1:** ESC-01…07, 18, 22, 23 y 24 cubiertos por Pest, Playwright E2E, carga k6 o la carrera de
  concurrencia; la puerta G3 no se declara aprobada y requiere revisión humana explícita.

**Verificación ejecutada:** `composer quality` en verde con Pint limpio, PHPStan nivel 8 sin errores,
`composer audit --locked` sin avisos y Pest **211 pruebas / 1130 aserciones**. Se actualizó `laravel/reverb` de
**1.13.0 a 1.15.0** por avisos de seguridad. No se añadieron librerías PHP nuevas para operación.

---

## 2. Detalle por tarea

### T-170 — ADR-009, despliegue a *staging*, respaldo/restauración y TLS `[~]`

**Implementado y versionado**

- `docs/adr/ADR-009-deployment-hosting.md`: decisión de un VPS Linux por entorno (staging y, más adelante,
  producción) con Docker Engine y Compose v2; alternativas descartadas (PaaS gestionado, Kubernetes, sin
  contenedores, MySQL/Redis públicos, TLS autofirmado permanente, respaldos sin verificación, creación implícita de
  base destino); consecuencias y trazabilidad. Estado: **Aceptado (sujeto a ratificación en G3)**.
- `compose.staging.yaml`: `app` (PHP-FPM), `scheduler`, `nginx` (único servicio con puertos 80/443), `mysql:8.4` y
  `redis:7-alpine` sin puertos publicados, redes internas, volúmenes persistentes, *healthchecks* y `certbot` bajo el
  perfil `tools`.
- `infra/docker/php/Dockerfile` (objetivos `development` y `production` con OPcache y pool PHP-FPM de 20 hijos),
  `infra/docker/php/{php.prod.ini,fpm-pool.conf}` y `infra/docker/nginx/Dockerfile` con compilación de activos Vite y
  publicación de `public/`.
- `infra/docker/nginx/templates/staging.conf.template`: redirección HTTP→HTTPS, reto ACME por *webroot*, TLS 1.2/1.3,
  HSTS, cabeceras de seguridad, `Host` intacto hacia FastCGI y `HTTPS=on`.
- `scripts/deploy-staging.sh` (validación de entorno, build/etiquetado por SHA corto, migraciones, `optimize`,
  certificado autofirmado inicial, solicitud Certbot y comprobación de `/api/v1/health`), `scripts/renew-tls.sh`,
  `infra/systemd/fadespace-certbot-renew.{service,timer}` y `infra/env/staging.env.example`.
- Respaldos: `scripts/backup-mysql.sh` (`mysqldump --single-transaction --quick --routines --triggers --events
  --hex-blob --set-gtid-purged=OFF`, gzip, `.sha256`, retención de 30 días y copia opcional `rclone`),
  `scripts/restore-mysql.sh` (SHA-256 y `gzip -t` antes de conectar; base destino explícita) y
  `scripts/verify-backup-restore.sh` (respaldo → base temporal → restauración → conteos y `CHECKSUM TABLE` por tabla →
  limpieza con `trap`), con soporte `BACKUP_MODE=docker|native`.
- `infra/systemd/fadespace-backup.{service,timer}` (respaldo diario a las 07:15 UTC, persistente).
- Runbooks `docs/runbooks/deployment-staging.md` y `docs/runbooks/backup-restore.md` (incluye copia externa `rclone`,
  PITR con *binlog* como objetivo de RPO 1 h y diagnóstico).

**Validado en local**

- `docker compose config --quiet` (local) y
  `docker compose --env-file infra/env/staging.env -f compose.staging.yaml config --quiet` (staging): salida 0.
- `bash -n scripts/*.sh`: todos los scripts con sintaxis válida.
- Plantilla Nginx renderizada con `envsubst` y `nginx -t`: válida.
- Simulacro de respaldo/restauración con MySQL 8.4.3 local en modo `native`: **18 tablas**, **3.847 filas**,
  **0 discrepancias** de conteo/checksum, `result=OK`
  (`docs/status/evidence/E-07/backup-restore-drill.txt`).
- Prueba de manipulación: una copia alterada del respaldo falla la verificación SHA-256 con salida 1 antes de
  conectarse a MySQL y no deja bases temporales (`docs/status/evidence/E-07/backup-tamper-check.txt`).

**Pendiente que impide marcar T-170 como `[x]`**

El daemon Docker no estaba disponible en la máquina local (`npipe:////./pipe/dockerDesktopLinuxEngine`), por lo que
no se ejecutaron `docker build`/`docker compose up` ni el respaldo en modo `docker`. Tampoco había VPS, DNS,
credenciales de Let's Encrypt/Correo ni acceso para ejecutar un despliegue público real, programar los *timers*
systemd en un servidor, probar `rclone`/PITR o activar el monitor externo. Todo eso queda documentado en los
runbooks y debe ejecutarse al provisionar *staging*.

### T-171 — Pruebas de carga F1 y concurrencia MySQL/Redis `[x]`

Se ejecutaron desde `backend/tests/Load/` contra un entorno local con **MySQL 8.4.3**, **Redis 5.0.14.1**,
**Nginx 1.30.6** y **8 workers PHP-CGI 8.4.12** con OPcache y `PHP_FCGI_MAX_REQUESTS=5000` (el valor por defecto de
500 hacía que los workers salieran durante las pruebas repetidas). Variables Laravel: `APP_ENV=local`,
`APP_DEBUG=false`, `LOG_CHANNEL=stderr`, `CACHE_STORE=redis`, `SESSION_DRIVER=array`, `QUEUE_CONNECTION=sync`,
`BROADCAST_CONNECTION=log`.

| Prueba | Escenario | Resultado | Evidencia |
|---|---|---|---|
| Disponibilidad | 200 tenants × 22 franjas (fecha 2026-12-26); k6 v2.4.0, 50 req/s × 20 s = **1.000 iteraciones** | p95 **84,93 ms** (< 300 ms), p99 **103,95 ms**, máx. 125,72 ms; `http_req_failed` 0,001 y checks 0,999 (umbral errores < 1 %, checks > 99 %); umbrales en verde | `docs/status/evidence/E-07/load-availability-summary.json` |
| Confirmación | 20 VUs, **400 iteraciones** únicas (tenant, franja) con `Idempotency-Key` por intento | p95 **413,79 ms** (< 600 ms), p99 **475,55 ms**, máx. 500,34 ms; 0 errores, checks 1,0; umbrales en verde | `docs/status/evidence/E-07/load-confirmation-summary.json` |
| Carrera 50-way | 50 confirmaciones simultáneas sobre la misma franja (`curl_multi`) | **1 × 201** (`confirmed`) + **49 × 409** (`SLOT_TAKEN`), 0 errores de transporte, **1 cita** en BD; 1.494 ms | `docs/status/evidence/E-07/concurrency-race.json` |

Estado final de la base de prueba tras sembrar, cargar y correr la carrera: **201 tenants** (200 sembrados + 1 del
escenario de carrera) y **401 citas** (400 de confirmación + 1 de la carrera); el respaldo del simulacro contiene
3.847 filas en 18 tablas.

Nota honesta sobre el 0,1 % de errores en disponibilidad: una de las 1.000 peticiones falló por un error transitorio
de sockets del entorno local de Windows (`SQLSTATE[HY000] [2002] Solo se permite un uso de cada dirección de
socket...`), no por una respuesta de dominio; aun así queda registrado en el resumen y cumple el umbral `< 1 %`. Esas
métricas son de *loopback* en una sola máquina y no sustituyen una medición en el *staging* público (pendiente en
T-170).

### T-172 — Verificación Gherkin F1 y release gate G3 `[~]`

| Escenario | Verificación principal | Estado local |
|---|---|---|
| ESC-01 Reserva Zero-Login exitosa | `tests/Feature/Booking/ZeroLoginBookingTest`, `tests/Feature/Booking/BookingPageTest`, `tests/e2e/booking.spec.js` | Verificado |
| ESC-02 El *hold* bloquea la franja | `tests/Feature/Booking/SlotHoldTest` | Verificado |
| ESC-03 El *hold* expira a los 180 s | `tests/Feature/Booking/SlotHoldTest` | Verificado |
| ESC-04 Concurrencia sin overbooking | `tests/Integration/Booking/ConcurrentBookingTest` + `tests/Load/booking-race.php` sobre MySQL 8.4/Redis reales | Verificado en local |
| ESC-05 OTP inválido o vencido | `tests/Feature/Booking/OtpTest` | Verificado |
| ESC-06 "Primer disponible" | `tests/Unit/Domain/Scheduling/FirstAvailableSelectorTest`, `BookingPageTest` | Verificado |
| ESC-07 Aislamiento multi-tenant | `tests/Integration/Tenancy/TenantIsolationTest`, `BookingPageTest` | Verificado |
| ESC-18 Cancelación del cliente en ventana | `tests/Feature/Booking/CustomerCancelTest`, `tests/e2e/booking.spec.js` | Verificado |
| ESC-22 Permisos por rol | `tests/Feature/Auth/RolePermissionsTest` | Verificado |
| ESC-23 Límite de envíos de OTP | `tests/Feature/Booking/OtpTest` | Verificado |
| ESC-24 Transición de estado inválida | `tests/Unit/Domain/Scheduling/AppointmentStateMachineTest` | Verificado |

La verificación técnica de los escenarios F1 está completa. **G3 no se declara aprobada:** conforme a C-16 exige
revisión y aprobación humana explícita, por lo que T-172 permanece `[~]` hasta que la persona responsable firme la
puerta. El criterio de salida funcional de F1 (reserva de punta a punta sin overbooking, aislamiento y concurrencia
en verde) está cubierto en local, pero el release público sigue condicionado a T-170 y a G3.

---

## 3. Respaldo y restauración (detalle)

- Respaldo generado por `verify-backup-restore.sh` en modo `native`:
  `fadespace-fadespace_load-20261219T161802Z.sql.gz`, **104.807 bytes**, SHA-256
  `30b5282fc6b9da3897ae11c3beb775f7bde7d1ab5e3f83b96607d73079dbfca8`.
- Base temporal `fadespace_restore_20261219161802` creada, restaurada y eliminada por el `trap` de limpieza.
- Verificación tabla por tabla con `COUNT(*)` y `CHECKSUM TABLE`: 18 tablas, 3.847 filas, 0 discrepancias.
- Prueba de integridad: copia alterada → `sha256sum: FAILED`, `[restore-mysql] ERROR: La verificación SHA-256 falló.`,
  código de salida 1, sin crear `fadespace_tamper_target`; `SHOW DATABASES LIKE 'fadespace%'` solo muestra
  `fadespace_load`.

---

## 4. Hallazgos y correcciones

1. **Serialización de caché en Redis (Laravel 13).** `config/cache.php` tenía `serializable_classes => false`, por lo
   que `TenantRecord` cacheado en Redis se leía como `__PHP_Incomplete_Class` y las peticiones posteriores devolvían
   404 `TENANT_NOT_FOUND`. Se añadió una allowlist explícita con las clases de dominio cacheadas (`TenantRecord`,
   `TenantId`, `BrandColors`, `BusinessDay`, `BusinessHours`, `Plan`, `TenantDomain`, `TenantSettings`,
   `TenantStatus`), sin introducir dependencias (C-17).
2. **Carrera de confirmación por *snapshot* de InnoDB.** La primera versión de la prueba 50-way sobre MySQL real
   produjo 8 respuestas `201`, 42 `409` y 8 filas para la misma franja: `ConfirmAppointment` hacía un `SELECT` normal
   de idempotencia antes de `lockBarber()`, fijando el *snapshot* REPEATABLE READ antes de esperar el *lock* y
   revalidando sobre datos obsoletos. Se movió `lockBarber()` a la primera lectura de la transacción y se aplicó el
   mismo orden en `CancelAppointment`, `MarkNoShow` y `ExpirePendingAppointments`. Resultado final: 1 × 201, 49 × 409,
   1 cita.
3. **Scripts k6.** Faltaba `import exec from 'k6/execution'`; sin él se duplicaban tenant/franja por VU y la
   confirmación fallaba por conflictos. También se corrigió la lectura de umbrales del submetric de duración
   (`http_req_duration{endpoint:...}`) en `handleSummary` y las rutas de ejemplo de `K6_SUMMARY_PATH` en comentarios y
   README.
4. **Carrera de *holds*/trabajos programados.** El mismo orden *lock* → lectura se aseguró en cancelación, no-show y
   expiración de pendientes para evitar revalidaciones con *snapshot* obsoleto.
5. **PHPStan en scripts de carga.** `seed-load-data.php` y `booking-race.php` normalizan el resultado de `getopt()`
   antes de leer opciones de texto.
6. **Aviso de seguridad.** `laravel/reverb` se actualizó de 1.13.0 a 1.15.0 en `composer.lock`; `composer audit`
   quedó limpio y la suite completa siguió en verde.

---

## 5. Verificación ejecutada

```text
composer quality
  pint --test                       → passed
  phpstan analyse (nivel 8)         → passed, errors: 0
  composer audit --locked           → sin avisos de seguridad
  php artisan test --compact        → 211 pruebas / 1130 aserciones en verde
```

```text
docker compose config --quiet                                      → exit 0
docker compose --env-file infra/env/staging.env \
  -f compose.staging.yaml config --quiet                           → exit 0
bash -n scripts/*.sh                                               → exit 0
plantilla Nginx renderizada + nginx -t                             → exit 0
verify-backup-restore.sh (BACKUP_MODE=native)                      → result=OK
restore-mysql.sh con respaldo alterado                             → exit 1 (SHA-256 FAILED)
k6 availability.js  (50 req/s × 20 s)                              → p95 84,93 ms, thresholds OK
k6 confirmation.js  (20 VUs, 400 iteraciones)                      → p95 413,79 ms, thresholds OK
php tests/Load/booking-race.php (50 simultáneas)                   → result=OK, 1×201 / 49×409 / 1 cita
```

El job `infra` de CI ahora valida también `compose.staging.yaml` con la plantilla `.example` y `bash -n
scripts/*.sh`; el primer *run* remoto de ese cambio queda pendiente porque no se hizo *push*.

---

## 6. Límites y pendientes explícitos

| Elemento | Estado | Dónde se cierra |
|---|---|---|
| Despliegue público en *staging* (VPS Linux, DNS, TLS Let's Encrypt, *healthcheck* HTTPS) | Artefactos y runbook listos; no ejecutado (sin VPS/DNS/credenciales y sin daemon Docker local) | T-170 (`[~]`) al provisionar el servidor |
| `docker build` y `docker compose up` de `compose.staging.yaml` | Solo validado `compose config`; el daemon Docker no estaba disponible en local | T-170 en VPS o máquina con Docker |
| Respaldo diario programado, retención, `rclone`, PITR con *binlog* y *timers* systemd | Simulacro local en modo `native` OK; ejecución en servidor pendiente | T-170 / runbook `backup-restore.md` |
| Monitoreo externo y alertas de disponibilidad | Sonda y alerta definidas en el runbook; sin activar | T-170 / T-206 / T-344 |
| Medición de carga en *staging* público | k6 en local con MySQL/Redis reales en verde | T-170 cuando exista *staging* |
| Aprobación humana de G3 (F1) | Verificación Gherkin F1 completa en local; la puerta no se declara aprobada (C-16) | T-172 (`[~]`) / revisión humana |
| Verificación WebPageTest con dispositivo real (T-164, E-06) | Sigue pendiente; Lighthouse CI y Playwright cubren el presupuesto en local/CI | T-164 (`[~]`) |
| Primer *run* remoto del job `infra` con los nuevos pasos y reaplicación de protección de rama | Workflow actualizado; sin *push* ni `gh` autenticado en este entorno | Primer *push*/PR y `apply-branch-protection.ps1` |

---

## 7. Inventario de archivos principales

```text
docs/
  adr/ADR-009-deployment-hosting.md · adr/README.md
  runbooks/{deployment-staging,backup-restore}.md
  03-tasks.md · 04-traceability.md · ci.md
  status/E-07-report.md
  status/evidence/E-07/{load-availability-summary,load-confirmation-summary,concurrency-race}.json
  status/evidence/E-07/{backup-restore-drill,backup-tamper-check}.txt
compose.staging.yaml · .github/workflows/ci.yml
infra/
  docker/php/{Dockerfile,php.prod.ini,fpm-pool.conf}
  docker/nginx/{Dockerfile,templates/staging.conf.template}
  env/staging.env.example
  systemd/fadespace-{backup,certbot-renew}.{service,timer}
scripts/
  deploy-staging.sh · renew-tls.sh
  backup-mysql.sh · restore-mysql.sh · verify-backup-restore.sh
backend/
  config/cache.php
  app/Application/Booking/{ConfirmAppointment,CancelAppointment,MarkNoShow,ExpirePendingAppointments}.php
  tests/Load/{seed-load-data.php,availability.js,confirmation.js,booking-race.php,README.md}
  composer.lock   (laravel/reverb 1.15.0)
```

---

## 8. Control de cambios del informe

| Versión | Fecha | Cambio |
|---|---|---|
| 1.0 | 2026-12-19 | Informe inicial de E-07: T-171 completada en local (disponibilidad p95 84,93 ms; confirmación p95 413,79 ms; carrera 50-way 1×201/49×409/1 cita sobre MySQL 8.4.3 y Redis reales); T-170 parcial (ADR-009, Compose staging, TLS, respaldo/restauración y runbooks validados en local; VPS real pendiente); T-172 parcial (Gherkin F1 verificado; G3 pendiente de aprobación humana); correcciones de caché Redis, orden de *lock* InnoDB, k6 y PHPStan; `composer quality` con Pest 211/1130 y auditoría limpia. |
