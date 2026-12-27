# Supervisor — procesos de FadeSpace

Configuración de referencia para desplegar **Laravel Reverb** sin Docker Compose
(T-201, RF-27, RNF-18). En `compose.staging.yaml` el servicio `reverb` ya se
gestiona con `restart: unless-stopped` y su *healthcheck* (`GET /up`), por lo que
Supervisor solo es necesario en un VPS con PHP-FPM nativo o si se prefiere
gestionar los procesos dentro de un contenedor.

## Archivos

| Archivo | Uso |
|---|---|
| `reverb.conf` | Programa `fadespace-reverb`: `php artisan reverb:start --host=0.0.0.0 --port=8080` con reinicio automático |
| `supervisord.conf` | Configuración base que incluye `/etc/supervisor/conf.d/*.conf` |

## Instalación (Ubuntu/Debian)

```bash
sudo apt-get install -y supervisor
sudo ln -s /var/www/html/infra/supervisor/reverb.conf /etc/supervisor/conf.d/fadespace-reverb.conf
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl status fadespace-reverb
```

Si el binario de PHP no está en `/usr/local/bin/php` (por ejemplo
`/usr/bin/php8.4`), ajustar `command=` en `reverb.conf`. Verificar antes que las
extensiones `pcntl`, `posix` y `sockets` están presentes (`php -m`) y, para
producción con muchas conexiones simultáneas, instalar `ext-ev` (epoll) en el
PHP del host; la imagen `infra/docker/php/Dockerfile` ya lo incluye.

## Escalado horizontal

- Reverb usa Redis Pub/Sub (`REVERB_SCALING_ENABLED=true`,
  `REVERB_SCALING_CHANNEL=reverb`) para retransmitir eventos entre nodos.
- El balanceo se hace en Nginx (`/app/` → `reverb:8080` o varios `server` en un
  `upstream` con `ip_hash`/`least_conn` para sesiones WebSocket). En Compose:
  `docker compose --env-file infra/env/staging.env -f compose.staging.yaml up -d --scale reverb=2 reverb`
  (el script `scripts/deploy-staging.sh` admite `REVERB_REPLICAS=2`).
- No usar `numprocs > 1` con el mismo puerto en un host; las réplicas van en
  hosts/contenedores distintos.

## Operación

```bash
sudo supervisorctl restart fadespace-reverb
sudo tail -f /var/log/supervisor/fadespace-reverb.log
curl -fsS http://127.0.0.1:8080/up   # {"health":"OK"}
```

Comprobar el estado de los canales con `php artisan realtime:probe --count=5`
en el mismo entorno y el monitor sintético de `docs/runbooks/realtime-monitoring.md`.
