# Runbook — Despliegue de staging/producción (VPS + Docker Compose)

**Alcance:** T-170 / ADR-009 · **Entorno objetivo:** VPS Linux (Ubuntu 24.04 LTS recomendado) con Docker Engine y
Docker Compose v2 · **Estado:** procedimiento versionado y validado en local (config de Compose, sintaxis Nginx y
scripts); el despliegue público en un servidor real queda pendiente de credenciales/DNS del entorno de staging.

---

## 1. Arquitectura del entorno

```text
Internet :80/:443
        │
   ┌────▼─────┐     red interna Docker (backend)
   │  nginx   ├──────────────┬───────────────┬──────────────┬──────────────┐
   │ TLS/HSTS │  /app/ WSS   │               │              │              │
   └────┬─────┘              │               │              │              │
        │ FastCGI         ┌──▼──────┐    ┌───▼────┐    ┌────▼────┐    ┌────▼────┐
        └────────────────►│  app    │    │ reverb │    │  mysql  │    │  redis  │
                          │ PHP-FPM │    │ :8080  │    │  8.4    │    │  7      │
                          └────┬────┘    └────────┘    └─────────┘    └─────────┘
                               │         (N réplicas; Redis Pub/Sub para escalado)
                          ┌────▼──────┐
                          │ scheduler │  php artisan schedule:work
                          └───────────┘
```

- Solo `nginx` publica puertos (`80`, `443`). MySQL, Redis y Reverb (`8080`) no tienen puertos publicados;
  Nginx expone Reverb por el mismo dominio en `wss://<STAGING_DOMAIN>/app/` (WebSocket sin *buffering*).
- `compose.staging.yaml` usa la red `backend`, volúmenes nombrados (`mysql-data`, `redis-data`, `app-storage`,
  `certbot-conf`, `certbot-www`) y secretos en `infra/env/staging.env` (ignorado por git).
- Imágenes: `fadespace-staging-app:<APP_IMAGE_TAG>` (objetivo `production` del Dockerfile PHP, compartida por
  `app`, `scheduler` y `reverb`; incluye `ext-ev` para el bucle de eventos de Reverb) y
  `fadespace-staging-nginx:<APP_IMAGE_TAG>`.
- Reverb arranca con `BROADCAST_CONNECTION=reverb`, `REVERB_HOST=reverb`, `REVERB_PORT=8080`,
  `REVERB_SCALING_ENABLED=true` y `REVERB_SCALING_CHANNEL=reverb`; la app publica por la API HTTP interna
  de Reverb y los clientes se conectan por WSS al proxy `/app/` de Nginx.

---

## 2. Requisitos previos (una vez por servidor)

1. **DNS:** registro `A`/`AAAA` de `STAGING_DOMAIN` apuntando al VPS. Comprobar desde fuera:

   ```bash
   dig +short staging.example.com
   ```

2. **Firewall:** permitir solo SSH (restringido a IP del operador si es posible), HTTP 80 y HTTPS 443. No abrir
   3306 ni 6379.

3. **Docker Engine + Compose v2 + git + curl** (Ubuntu):

   ```bash
   sudo apt-get update
   sudo apt-get install -y ca-certificates curl git openssl
   # Instalar Docker Engine y el plugin docker compose desde el repositorio oficial de Docker.
   docker --version
   docker compose version   # requiere >= 2.20 por el uso de `up --wait`
   ```

4. **Usuario y directorio de la aplicación:**

   ```bash
   sudo useradd --create-home --shell /bin/bash fadespace || true
   sudo mkdir -p /opt/fadespace /etc/fadespace /var/backups/fadespace/staging
   sudo chown -R fadespace:fadespace /opt/fadespace /var/backups/fadespace/staging
   sudo usermod -aG docker fadespace
   # Cerrar y reabrir la sesión SSH del usuario fadespace para aplicar el grupo docker.
   ```

5. **Código:**

   ```bash
   sudo -iu fadespace
   git clone <url-del-repositorio> /opt/fadespace
   cd /opt/fadespace
   git checkout <rama-o-tag>
   ```

6. **Secretos del entorno:**

   ```bash
   cd /opt/fadespace
   cp infra/env/staging.env.example infra/env/staging.env
   chmod 600 infra/env/staging.env
   # Editar: APP_KEY, APP_URL, DB_PASSWORD, DB_ROOT_PASSWORD, REDIS_PASSWORD,
   # REVERB_APP_ID, REVERB_APP_KEY, REVERB_APP_SECRET, REVERB_ALLOWED_ORIGINS,
   # STAGING_DOMAIN, LETSENCRYPT_EMAIL, LETSENCRYPT_STAGING (1 para ensayo, 0 para confiable),
   # TWILIO_ACCOUNT_SID, TWILIO_AUTH_TOKEN y TWILIO_FROM (OTP real; D-04).
   ```

   Generar secretos aleatorios para Reverb (`REVERB_APP_KEY` y `REVERB_APP_SECRET`) por ejemplo con
   `openssl rand -hex 24`; `REVERB_APP_ID` es un entero que identifica la app (p. ej. `100001`).
   `REVERB_ALLOWED_ORIGINS` debe ser una lista separada por comas con el dominio público
   (`https://<STAGING_DOMAIN>`), no `*` en producción.

   Generar `APP_KEY` (sin arrancar la app):

   ```bash
   docker compose --env-file infra/env/staging.env -f compose.staging.yaml \
     run --rm --no-deps --entrypoint php app artisan key:generate --show
   ```

   Pegar el resultado en `APP_KEY=base64:...`. Verificar que no queden valores `cambia-esta-...` ni
   `example.com` en dominio/correo.

   **OTP/Twilio (ADR-006, D-04):** el flujo público de reserva envía el código por SMS real. Dejar
   `BOOKING_OTP_CHANNEL=sms`, `BOOKING_OTP_DEBUG=false` y completar `TWILIO_ACCOUNT_SID`,
   `TWILIO_AUTH_TOKEN` y `TWILIO_FROM` con credenciales reales de Twilio. `deploy-staging.sh` rechaza
   `BOOKING_OTP_CHANNEL=log`, `BOOKING_OTP_DEBUG=true` y credenciales Twilio vacías o de ejemplo; estas
   variables son también requisito previo de cualquier prueba de OTP en *staging* (P-15, T-137/T-138).

7. **Validar la configuración antes de desplegar:**

   ```bash
   cd /opt/fadespace
   docker compose --env-file infra/env/staging.env -f compose.staging.yaml config --quiet
   ```

---

## 3. Despliegue

```bash
cd /opt/fadespace
./scripts/deploy-staging.sh
```

El script (`scripts/deploy-staging.sh`) realiza, en orden:

1. Comprueba variables obligatorias (incluidas `REVERB_APP_ID`, `REVERB_APP_KEY`,
   `REVERB_APP_SECRET` y, con `BOOKING_OTP_CHANNEL=sms`, `TWILIO_ACCOUNT_SID`, `TWILIO_AUTH_TOKEN` y
   `TWILIO_FROM`), ausencia de placeholders (`cambia-esta-...`/`change-me...`), rechazo de
   `BOOKING_OTP_CHANNEL=log`/`BOOKING_OTP_DEBUG=true` y `docker compose config`.
2. Construye `app` y `nginx` con la etiqueta `APP_IMAGE_TAG` (SHA corto de git).
3. Levanta `mysql` y `redis` y espera sus *healthchecks*.
4. Levanta `app` y `scheduler` y espera a que `app` esté sano.
5. Levanta `reverb` con `REVERB_REPLICAS` réplicas (por defecto `1`; el comando es
   `docker compose up -d --wait --scale reverb=$REVERB_REPLICAS reverb`) y espera su healthcheck
   `GET /up`.
6. Ejecuta `php artisan migrate --force` y `php artisan optimize` dentro de `app`.
7. Si no existe certificado para `STAGING_DOMAIN`, genera uno autofirmado temporal en el volumen
   `certbot-conf`, arranca Nginx (que espera a `reverb` sano), solicita el certificado real con
   `certbot certonly --webroot` y recarga Nginx. Con `LETSENCRYPT_STAGING=1` usa la CA de ensayo de
   Let's Encrypt; con `0` emite el certificado confiable.
8. Comprueba `GET https://<dominio>/api/v1/health` (reintentos) y falla si no responde.

Opciones útiles:

| Variable | Efecto |
|---|---|
| `APP_IMAGE_TAG=<sha>` | Despliega/etiqueta una imagen concreta (usado también para *rollback*). |
| `REVERB_REPLICAS=<n>` | Número de réplicas del servicio `reverb` (por defecto `1`); comparten Redis Pub/Sub. |
| `FORCE_CERTBOT=1` | Fuerza una nueva emisión aunque el certificado exista. |
| `SKIP_CERTBOT=1` | No emite certificado real; deja el autofirmado temporal (solo diagnóstico). |
| `SKIP_HEALTHCHECK=1` | Omite la comprobación HTTPS final. |
| `ENV_FILE=...` / `COMPOSE_FILE=...` | Rutas alternativas de entorno/Compose. |

Tras un ensayo con `LETSENCRYPT_STAGING=1`, cambiar a `0` y ejecutar `FORCE_CERTBOT=1 ./scripts/deploy-staging.sh`
para obtener el certificado confiable.

### Primer administrador de staging

El despliegue no siembra datos de demostración. Para crear un tenant de prueba y su administrador:

```bash
docker compose --env-file infra/env/staging.env -f compose.staging.yaml \
  exec -T app php artisan tenant:create "Barbería Staging" staging.example.com --json
```

(revisar opciones con `php artisan tenant:create --help`; usar una contraseña robusta y no reutilizar la de
demostración local).

---

## 4. Renovación TLS

Certbot renueva cuando quedan menos de 30 días. Programar la comprobación dos veces al día con systemd:

```bash
sudo cp /opt/fadespace/infra/systemd/fadespace-certbot-renew.service /etc/systemd/system/
sudo cp /opt/fadespace/infra/systemd/fadespace-certbot-renew.timer /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now fadespace-certbot-renew.timer
sudo systemctl list-timers 'fadespace-*'
```

El servicio ejecuta `scripts/renew-tls.sh`: `certbot renew --webroot`, `nginx -t` y `nginx -s reload`.
Alternativa con cron:

```cron
17 3,15 * * * cd /opt/fadespace && ./scripts/renew-tls.sh >> /var/log/fadespace-renew.log 2>&1
```

Comprobación manual:

```bash
cd /opt/fadespace
./scripts/renew-tls.sh
docker compose --env-file infra/env/staging.env -f compose.staging.yaml \
  exec -T certbot certbot certificates
```

---

## 5. Operación y verificación

```bash
cd /opt/fadespace
COMPOSE="docker compose --env-file infra/env/staging.env -f compose.staging.yaml"

$COMPOSE ps
$COMPOSE logs --tail=100 app nginx scheduler reverb
curl -fsS https://<STAGING_DOMAIN>/api/v1/health
$COMPOSE exec -T app php -r 'echo @file_get_contents("http://reverb:8080/up") ?: "down";'
curl -sI http://<STAGING_DOMAIN>/ | head -n 5        # 301 → https
curl -sI https://<STAGING_DOMAIN>/reservar | grep -i strict-transport-security
openssl s_client -connect <STAGING_DOMAIN>:443 -servername <STAGING_DOMAIN> </dev/null 2>/dev/null \
  | openssl x509 -noout -issuer -dates
```

**Tiempo real (E-08):** el servicio `reverb` debe estar `healthy` (`GET /up` → `{"health":"OK"}`) y Nginx
proxya `wss://<STAGING_DOMAIN>/app/` hacia `reverb:8080`. Validar tras el despliegue con una sonda de
latencia (`mobile/packages/fadespace_realtime/tool/latency_probe.dart`) y, en una ventana de mantenimiento,
la prueba de carga de 1.000 conexiones (`backend/tests/Load/ws-latency.mjs`). Para escalar réplicas:
`REVERB_REPLICAS=2 ./scripts/deploy-staging.sh` (o `docker compose ... up -d --wait --scale reverb=2 reverb`).
El procedimiento completo de monitoreo, carga y degradación está en `docs/runbooks/realtime-monitoring.md`.

**Disponibilidad (RNF-05):** configurar una sonda externa cada 5 minutos contra
`https://<STAGING_DOMAIN>/api/v1/health` (por ejemplo UptimeRobot, Healthchecks.io o cron remoto) con alerta
al correo del operador; el endpoint devuelve `200` con estado de base de datos y versión. Revisar además
`docker compose ps` y el estado de los timers de respaldo.

---

## 6. Actualización y *rollback*

### Actualización

```bash
cd /opt/fadespace
git fetch --tags
git checkout <nuevo-tag-o-sha>
./scripts/deploy-staging.sh
```

Las migraciones deben ser compatibles hacia atrás en dos pasos (expandir → contraer, RNF-20): primero se
despliega el código que tolera el esquema anterior y luego se contrae en un despliegue posterior.

### Rollback

Las imágenes quedan etiquetadas por SHA. Para volver a una versión anterior **sin revertir migraciones
incompatibles**:

```bash
cd /opt/fadespace
APP_IMAGE_TAG=<sha-anterior> ./scripts/deploy-staging.sh
```

Si el despliegue incluyó una migración incompatible (no debería ocurrir con expandir → contraer), restaurar el
respaldo previo siguiendo `docs/runbooks/backup-restore.md` y después desplegar la etiqueta anterior.

---

## 7. Diagnóstico rápido

| Síntoma | Comprobación / acción |
|---|---|
| `up --wait` falla en `mysql` | `docker compose ... logs mysql`; revisar `DB_ROOT_PASSWORD`/`DB_PASSWORD` y espacio en disco. |
| `app` no queda sano | `docker compose ... logs app`; verificar `APP_KEY` y permisos del volumen `app-storage`. |
| Nginx no arranca | Config mal renderizada o certificado ausente; `docker compose ... logs nginx`; revisar `STAGING_DOMAIN`. |
| Certbot falla el reto HTTP-01 | DNS no apunta al VPS, puerto 80 bloqueado o Nginx no sirve `/.well-known/acme-challenge/`. Probar `curl http://<dominio>/.well-known/acme-challenge/prueba` tras crear el archivo en el volumen. |
| `502` en HTTPS | `app` no está sano o Nginx no resuelve `app:9000`; `docker compose ... logs app nginx`. |
| WebSocket no conecta en `/app/` | `reverb` no está sano, Nginx sin dependencia de `reverb` o clave `REVERB_APP_KEY` incorrecta; revisar `docker compose ... logs reverb nginx` y `curl http://127.0.0.1:8080/up` dentro de la red interna. |
| Broadcasts caídos pero reservas funcionan | Reverb/Redis caídos: `RealtimeBroadcaster` registra `realtime.broadcast_failed` y no revierte la reserva; los clientes sondean cada 15 s (`docs/runbooks/realtime-monitoring.md` §5). |
| `419`/sesiones raras | Redis mal configurado (`REDIS_PASSWORD`) o sesión no persistente; revisar logs de `app`. |
| Disco lleno | Revisar retención de respaldos (`/var/backups/fadespace/staging`) y logs de Docker (`docker system df`). |

---

## 8. Validación local sin servidor (evidencia E-07)

Sin un VPS ni daemon Docker no es posible ejecutar el despliegue real; las piezas verificables en local son:

```bash
# Configuración de Compose (crear una copia temporal del env de ejemplo)
cp infra/env/staging.env.example infra/env/staging.env
docker compose --env-file infra/env/staging.env -f compose.staging.yaml config --quiet
docker compose config --quiet

# Sintaxis de scripts
bash -n scripts/deploy-staging.sh scripts/renew-tls.sh scripts/backup-mysql.sh \
  scripts/restore-mysql.sh scripts/verify-backup-restore.sh

# Sintaxis y arranque de Nginx con la plantilla renderizada (certificado autofirmado local)
# Ver docs/status/E-07-report.md §5 para los comandos exactos ejecutados.

# E-08 (Reverb): validación local sin daemon Docker
cp infra/env/staging.env.example infra/env/staging.env   # temporal; eliminar al terminar
docker compose --env-file infra/env/staging.env -f compose.staging.yaml config --quiet
node --check backend/tests/Load/ws-latency.mjs && node --check backend/tests/Load/ws-latency.js
# `nginx -t` con `default.conf` (local) y con `staging.conf.template` renderizada: OK
# Ver docs/status/evidence/E-08/infra-validation.txt
```

**Pendiente externo para cerrar T-170 al 100 %:** ejecutar `deploy-staging.sh` en un VPS con DNS y puertos
80/443 accesibles, obtener el certificado Let's Encrypt confiable, verificar renovación automática y registrar
la URL de staging y la sonda de disponibilidad.
