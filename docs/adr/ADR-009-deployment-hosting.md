# ADR-009 — Despliegue y hosting: VPS Linux con Docker Compose, TLS y respaldos verificables

- **Estado:** Aceptado (sujeto a ratificación en G3)
- **Fecha:** 2026-12-19
- **Requisitos:** C-03, C-15, C-17, RNF-02, RNF-05, RNF-10, RNF-13, RNF-17, RNF-18, RNF-20
- **Tareas:** T-170, T-171 (E-07); soporte a T-345 y T-346

## Contexto

F1 necesita un entorno *staging* desplegable y repetible para validar la reserva Zero-Login antes de la
puerta G3, junto con TLS, respaldo diario de MySQL con restauración probada y un procedimiento de
despliegue seguro. El proyecto ya usa Docker Compose en local (`compose.yaml`, T-100) con PHP-FPM,
Nginx, MySQL 8.4, Redis 7 y Reverb, y Laravel 13/PHP 8.4 (ADR-010).

Las restricciones son:

- presupuesto de un proyecto de un solo autor: evitar orquestadores y servicios gestionados con costo
  fijo antes de validar tracción;
- proveedor agnóstico: el mismo procedimiento debe servir en cualquier VPS Linux con Docker Engine y
  Compose v2 (por ejemplo Hetzner, DigitalOcean, OVH o un proveedor local);
- aislamiento multi-tenant por dominio (ADR-001): el proxy debe reenviar el `Host` original y no
  exponer MySQL ni Redis a Internet (C-03);
- RNF-17: respaldo diario de MySQL, retención de 30 días, RPO = 24 h (objetivo 1 h con *binlog*) y
  RTO = 4 h, con simulacro de restauración documentado y automatizable;
- RNF-10: TLS en el borde para HTTP y preparación para WSS en F2;
- C-17: toda decisión estructural y dependencia nueva debe quedar registrada; no se añaden librerías
  PHP nuevas para operación.

## Decisión

Se adopta **un VPS Linux por entorno (staging y, más adelante, producción) con Docker Engine y Docker
Compose v2**, orquestado con los artefactos versionados en el repositorio:

1. **Imágenes multi-etapa.**
   - `infra/docker/php/Dockerfile` conserva el objetivo `development` para `compose.yaml` local (con
     Xdebug/OPcache de desarrollo, dependencias de Composer con `require-dev` y código montado) y
     añade el objetivo `production`: `composer install --no-dev`, OPcache sin validación de timestamps,
     pool PHP-FPM con `pm.max_children=20`, código de aplicación y `public/build` compilado con Vite.
   - `infra/docker/nginx/Dockerfile` publica el mismo `public/` y `public/build` desde una etapa de
     activos Node 24, de modo que Nginx solo necesita el árbol estático y PHP-FPM.
   - `scripts/e2e-server.mjs` y las pruebas no viajan en la imagen de producción.
2. **`compose.staging.yaml` como definición de entorno.**
   - `app` (PHP-FPM) y `scheduler` (`php artisan schedule:work`) comparten imagen y volumen
     `app-storage`; ambos hablan por la red interna `backend`.
   - `nginx` es el único servicio con puertos publicados (`80` y `443`); termina TLS y envía FastCGI a
     `app:9000` con `HTTPS=on` y `Host` intacto.
   - `mysql:8.4` y `redis:7-alpine` **no publican puertos**; usan volúmenes nombrados persistentes y
     contraseñas obligatorias desde `infra/env/staging.env` (no versionado).
   - `certbot` vive bajo el perfil `tools` y solo se invoca con `docker compose run --rm`.
3. **TLS con Let's Encrypt y reto HTTP-01 por *webroot*.**
   - Nginx sirve `/.well-known/acme-challenge/` desde un volumen compartido con Certbot y redirige
     todo lo demás a HTTPS.
   - El primer despliegue genera un certificado autofirmado temporal (contenedor Alpine + OpenSSL)
     para que Nginx arranque, solicita el certificado real con `certbot certonly --webroot` (usando la
     CA de *staging* si `LETSENCRYPT_STAGING=1`) y recarga Nginx. Los despliegues siguientes
     reutilizan el certificado salvo `FORCE_CERTBOT=1`.
   - La renovación es responsabilidad de `scripts/renew-tls.sh`, programado por un *timer* systemd
     (dos veces al día) o cron; incluye `nginx -t` antes de recargar.
   - Configuración TLS: solo TLS 1.2/1.3, HSTS de un año, `X-Content-Type-Options`, `X-Frame-Options`,
     `Referrer-Policy` y `Permissions-Policy`; `server_tokens off`.
4. **Despliegue con `scripts/deploy-staging.sh`.**
   - Valida variables obligatorias y `docker compose config`.
   - Construye y etiqueta imágenes con el SHA corto de Git (`APP_IMAGE_TAG`), levanta MySQL/Redis con
     *healthcheck*, ejecuta `php artisan migrate --force` y `php artisan optimize` en el contenedor
     `app`, asegura TLS y comprueba `GET /api/v1/health` por HTTPS.
   - El *rollback* consiste en desplegar una etiqueta anterior (`APP_IMAGE_TAG=<sha>`), ejecutar
     migraciones compatibles expandir → contraer (RNF-20) y volver a arrancar `app`, `scheduler` y
     `nginx`.
5. **Respaldos diarios y simulacro de restauración.**
   - `scripts/backup-mysql.sh` produce un volcado `mysqldump` consistente (`--single-transaction
     --quick --routines --triggers --events --hex-blob --set-gtid-purged=OFF`), lo comprime con gzip,
     escribe un `.sha256` junto al archivo, aplica retención de 30 días y, si
     `BACKUP_OFFSITE_TARGET` está definido, copia ambos archivos con `rclone`.
   - `scripts/restore-mysql.sh` exige un archivo y una base destino explícitos, verifica `.sha256` y
     `gzip -t` antes de tocar la base y restaura con la misma configuración de conexión.
   - `scripts/verify-backup-restore.sh` encadena respaldo → creación de base temporal → restauración →
     comparación de conteos y `CHECKSUM TABLE` por tabla → limpieza de la base temporal. Se ejecuta
     en cada simulacro trimestral y en CI/validación local.
   - `infra/systemd/fadespace-backup.{service,timer}` programa el respaldo diario (07:15 UTC por
     defecto, persistente tras reinicios). Los *binlogs* de MySQL quedan disponibles en
     `mysql-data` para el objetivo de RPO de 1 h; su archivado/point-in-time recovery se documenta
     como paso operativo en el runbook.
   - Los scripts soportan `BACKUP_MODE=docker` (staging/producción) y `BACKUP_MODE=native`
     (validación local con binarios de MySQL sin Docker), de modo que el simulacro puede probarse en
     cualquier máquina sin depender del daemon.
6. **Monitoreo mínimo de disponibilidad.** El runbook define una sonda externa HTTPS cada 5 minutos
   contra `/api/v1/health` con alerta al correo del operador y la comprobación de `docker compose ps`;
   el monitor sintético completo y las métricas de F2 quedan en T-206/T-344.

## Alternativas descartadas

| Alternativa | Por qué no |
|---|---|
| Plataforma gestionada (Forge/Vapor/Cloud Run + MySQL gestionado) | Mayor costo fijo y dependencia de proveedor antes de tracción; el contrato de dominio multi-tenant por `Host` y las migraciones propias se pueden operar igual en un VPS. |
| Kubernetes | Sobredimensionado para un solo entorno pequeño y un mantenedor; añade plano de control, manifiestos y operación que no exige la spec. |
| Solo una máquina con Nginx/Apache y PHP nativo (sin contenedores) | Rompe la paridad con `compose.yaml`, complica fijar versiones de PHP/MySQL/Redis y hace el *rollback* manual y propenso a errores. |
| MySQL/Redis publicados en Internet | Viola C-03 y expone datos de todos los tenants; se mantienen en la red interna de Compose. |
| TLS con certificados autofirmados permanentes o sin TLS | Incumple RNF-10 y rompe el flujo de reserva/OTP; Let's Encrypt con reto *webroot* es gratuito y automatizable. |
| Respaldos solo con volumen de MySQL o `mysqldump` sin verificación | Un volumen no protege contra corrupción/borrado accidental y un respaldo no probado no cumple RNF-17 ni C-15; se añade `.sha256` y simulacro automatizado. |
| Crear base destino implícitamente al restaurar | Riesgo de sobrescribir producción por error; la base destino es obligatoria y el simulacro usa una base temporal desechable. |

## Consecuencias

**Positivas**

- Un solo flujo reproducible para staging y producción, con imágenes etiquetadas por commit y
  *rollback* rápido.
- Sin dependencias PHP nuevas: Certbot, Docker y systemd son infraestructura; el `composer.lock` solo
  se actualizó por avisos de seguridad (Reverb 1.15.0).
- Respaldos íntegros y restauración comprobable por cualquier persona con acceso al VPS o a un entorno
  local compatible.
- La aplicación sigue siendo *stateless* (RNF-18): sesiones, caché y colas viven en Redis y los
  archivos en el volumen `app-storage`; escalar `app` horizontalmente en F2 solo requiere réplicas
  detrás de Nginx.

**Negativas y mitigaciones**

- Un VPS es un punto único de falla → respaldo externo opcional con `rclone`, *snapshot* del
  proveedor recomendado en el runbook y procedimiento de reconstrucción documentado.
- El primer despliegue requiere DNS apuntando al VPS y puertos 80/443 accesibles → el runbook incluye
  verificación previa (`dig`, `curl`) y el script falla con mensaje claro si el reto ACME no llega.
- Certbot con `LETSENCRYPT_STAGING=1` emite certificados no confiables → solo para ensayos; el script
  relaja la verificación de `curl` únicamente en ese caso y el runbook exige cambiarlo a `0` en
  producción.
- La imagen `nginx` recompila activos con Node en lugar de reutilizar los de `app` → se acepta para
  mantener el Dockerfile de Nginx autocontenido; el costo de build es de segundos y queda cacheado.
- Los secretos viven en `infra/env/staging.env` del servidor con permisos `600` → nunca se versiona
  (`.gitignore` y `.dockerignore` lo excluyen) y la plantilla `.example` no contiene valores reales.

## Trazabilidad

| Artefacto | Ubicación |
|---|---|
| ADR | `docs/adr/ADR-009-deployment-hosting.md` |
| Imagen PHP multi-etapa | `infra/docker/php/Dockerfile`, `infra/docker/php/php.prod.ini`, `infra/docker/php/fpm-pool.conf` |
| Imagen y configuración TLS de Nginx | `infra/docker/nginx/Dockerfile`, `infra/docker/nginx/templates/staging.conf.template` |
| Orquestación de staging | `compose.staging.yaml`, `infra/env/staging.env.example` |
| Despliegue y TLS | `scripts/deploy-staging.sh`, `scripts/renew-tls.sh`, `infra/systemd/fadespace-certbot-renew.{service,timer}` |
| Respaldos y restauración | `scripts/backup-mysql.sh`, `scripts/restore-mysql.sh`, `scripts/verify-backup-restore.sh`, `infra/systemd/fadespace-backup.{service,timer}` |
| Runbooks | `docs/runbooks/deployment-staging.md`, `docs/runbooks/backup-restore.md` |
| Pruebas de carga | `backend/tests/Load/{seed-load-data.php,availability.js,confirmation.js,booking-race.php}` |
| Validación local | `docs/status/E-07-report.md` (compose config, sintaxis Nginx, simulacro backup/restore, carga y carrera) |

## Registro

| Versión | Fecha | Cambio |
|---|---|---|
| 1.0 | 2026-12-19 | ADR inicial: VPS Linux + Docker Compose, Nginx TLS con Let's Encrypt, MySQL/Redis internos, respaldo diario con `.sha256` y restauración verificada. Implementado y validado en local; despliegue público en staging y ratificación quedan pendientes de credenciales del servidor y de la puerta G3. |
