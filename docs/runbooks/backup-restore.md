# Runbook — Respaldo diario de MySQL y restauración probada

**Alcance:** T-170 / ADR-009 / RNF-17 · **Objetivos:** RPO = 24 h (1 h con *binlog*), RTO = 4 h, retención de
30 días · **Artefactos:** `scripts/backup-mysql.sh`, `scripts/restore-mysql.sh`,
`scripts/verify-backup-restore.sh`, `infra/systemd/fadespace-backup.{service,timer}`.

---

## 1. Qué hace el respaldo

`scripts/backup-mysql.sh` (modo `docker`, por defecto en el servidor):

1. Carga credenciales y configuración desde `infra/env/staging.env` (o `ENV_FILE`).
2. Ejecuta `mysqldump` **dentro del contenedor MySQL** con `--single-transaction --quick --routines
   --triggers --events --hex-blob --set-gtid-purged=OFF --no-tablespaces` (copia consistente en InnoDB sin
   bloquear escrituras).
3. Comprime con `gzip -9` en un archivo temporal, valida `gzip -t` y lo renombra a
   `fadespace-<base>-<YYYYMMDDTHHMMSSZ>.sql.gz`.
4. Escribe `fadespace-<base>-<timestamp>.sql.gz.sha256` con el hash SHA-256 del archivo.
5. Si `BACKUP_OFFSITE_TARGET` está definido, copia ambos archivos con `rclone` (por ejemplo
   `s3:fadespace-backups/staging` o un remoto SFTP/Backblaze B2).
6. Elimina archivos con más de `BACKUP_RETENTION_DAYS` (30 por defecto) días.
7. Imprime por stdout solo la ruta del respaldo creado; los mensajes van a stderr.

El script también soporta `BACKUP_MODE=native` para validar el procedimiento con binarios locales de MySQL
(`MYSQLDUMP_BIN`, `MYSQL_BIN`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`), sin Docker.

### Archivos generados

```text
/var/backups/fadespace/staging/
  fadespace-fadespace_staging-20261219T071500Z.sql.gz
  fadespace-fadespace_staging-20261219T071500Z.sql.gz.sha256
```

Permisos: directorio y archivos creados con `umask 077` (solo el usuario del servicio). El usuario del
servicio debe ser `fadespace` (o el propietario del directorio de respaldos).

---

## 2. Instalación del respaldo diario en el servidor

1. Crear el archivo de entorno del servicio (solo variables del script; no es el `.env` de Laravel):

   ```bash
   sudo tee /etc/fadespace/backup.env >/dev/null <<'EOF'
   BACKUP_MODE=docker
   ENV_FILE=/opt/fadespace/infra/env/staging.env
   COMPOSE_FILE=/opt/fadespace/compose.staging.yaml
   BACKUP_DIR=/var/backups/fadespace/staging
   BACKUP_RETENTION_DAYS=30
   # BACKUP_OFFSITE_TARGET=s3:fadespace-backups/staging
   # PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin
   EOF
   sudo chmod 600 /etc/fadespace/backup.env
   sudo chown root:root /etc/fadespace/backup.env
   ```

   El usuario `fadespace` debe poder ejecutar `docker` (grupo `docker`) y escribir en `BACKUP_DIR`.
   Si se usa `rclone`, instalarlo y configurar el remoto para el usuario que ejecuta el servicio.

2. Instalar el *timer* systemd:

   ```bash
   sudo cp /opt/fadespace/infra/systemd/fadespace-backup.service /etc/systemd/system/
   sudo cp /opt/fadespace/infra/systemd/fadespace-backup.timer /etc/systemd/system/
   sudo systemctl daemon-reload
   sudo systemctl enable --now fadespace-backup.timer
   ```

3. Verificar la ejecución inmediata y la programación:

   ```bash
   sudo systemctl start fadespace-backup.service
   journalctl -u fadespace-backup.service -n 50 --no-pager
   sudo systemctl list-timers 'fadespace-*'
   ls -lh /var/backups/fadespace/staging/
   cd /var/backups/fadespace/staging && sha256sum -c *.sha256
   ```

   El timer se ejecuta a las **07:15 UTC** (02:15 America/Bogota) con retardo aleatorio de hasta 10 minutos
   y `Persistent=true` (recupera ejecuciones perdidas tras un reinicio). Ajustar `OnCalendar` si cambia la
   zona horaria operativa.

4. Alternativa con cron:

   ```cron
   15 2 * * * /opt/fadespace/scripts/backup-mysql.sh >> /var/log/fadespace-backup.log 2>&1
   ```

---

## 3. Simulacro de restauración (trimestral y tras cambios de esquema)

El simulacro **no toca la base de producción/staging**: restaura en una base temporal (`fadespace_restore_*`)
dentro del mismo servidor MySQL, compara tabla por tabla y la elimina al terminar.

```bash
cd /opt/fadespace
BACKUP_MODE=docker ./scripts/verify-backup-restore.sh
```

El script:

1. Genera un respaldo nuevo (o usa `BACKUP_FILE=...` si se indica).
2. Crea la base temporal `fadespace_restore_<UTC>`.
3. Restaura con `scripts/restore-mysql.sh`, que verifica el `.sha256` y `gzip -t` antes de conectar.
4. Lista las tablas base de la base origen y compara para cada una:
   - `COUNT(*)` origen vs. restaurada;
   - `CHECKSUM TABLE` origen vs. restaurada.
5. Falla con código distinto de 0 si hay cualquier diferencia.
6. Elimina la base temporal incluso si el proceso falla.

Salida esperada (se archiva como evidencia del simulacro):

```text
backup_mode=docker
source_database=fadespace_staging
restore_database=fadespace_restore_20261219T081500Z
backup_file=/var/backups/fadespace/staging/fadespace-fadespace_staging-20261219T081500Z.sql.gz
backup_bytes=...
backup_sha256=...
tables_verified=...
rows_verified=...
checksum_mismatches=0
result=OK
```

También puede ejecutarse con un respaldo concreto:

```bash
BACKUP_MODE=docker BACKUP_FILE=/var/backups/fadespace/staging/fadespace-...sql.gz \
  ./scripts/verify-backup-restore.sh
```

### Validación local sin Docker

Con MySQL local (por ejemplo Laragon/MySQL 8.4) y un entorno de prueba:

```bash
export BACKUP_MODE=native
export DB_HOST=127.0.0.1 DB_PORT=3306 DB_DATABASE=fadespace_load
export DB_USERNAME=root DB_PASSWORD=...
export MYSQL_BIN=/ruta/a/mysql MYSQLDUMP_BIN=/ruta/a/mysqldump
export BACKUP_DIR=/ruta/temporal/backups
bash scripts/verify-backup-restore.sh
```

En Windows puede ejecutarse desde Git Bash; en Linux/macOS con los binarios de MySQL en `PATH`.

---

## 4. Restauración real de un incidente (RTO ≤ 4 h)

> **Precaución:** una restauración sobrescribe datos. Coordinar con el responsable del servicio y documentar
> el incidente antes de ejecutar.

1. **Contener y evaluar:** poner la aplicación en mantenimiento (`docker compose ... exec -T app php artisan
   down --render=errors::503` o detener `scheduler`/`nginx`), registrar hora de inicio y último respaldo
   disponible.
2. **Elegir el respaldo:** verificar integridad en una copia local o descargada de la copia externa:

   ```bash
   cd /var/backups/fadespace/staging
   sha256sum -c fadespace-<...>.sql.gz.sha256
   gzip -t fadespace-<...>.sql.gz
   ```

3. **Restaurar en una base nueva primero (cuando el tiempo lo permita):**

   ```bash
   cd /opt/fadespace
   BACKUP_MODE=docker RESTORE_CREATE_DATABASE=1 ./scripts/restore-mysql.sh \
     /var/backups/fadespace/staging/fadespace-<...>.sql.gz fadespace_staging_restore
   ```

   Validar conteos/checksums o una consulta de humo y luego apuntar la aplicación a la base restaurada
   cambiando `DB_DATABASE` en `infra/env/staging.env` y reiniciando `app`/`scheduler`, **o** restaurar
   directamente sobre `DB_DATABASE` si el incidente exige el procedimiento corto:

   ```bash
   BACKUP_MODE=docker ./scripts/restore-mysql.sh \
     /var/backups/fadespace/staging/fadespace-<...>.sql.gz "$DB_DATABASE"
   ```

4. **Reiniciar servicios y verificar:**

   ```bash
   COMPOSE="docker compose --env-file infra/env/staging.env -f compose.staging.yaml"
   $COMPOSE exec -T app php artisan migrate --force   # por si el respaldo es anterior al esquema actual
   $COMPOSE exec -T app php artisan optimize
   $COMPOSE restart app scheduler nginx
   curl -fsS https://<STAGING_DOMAIN>/api/v1/health
   ```

5. **Cerrar el incidente:** registrar RPO real (hora del último respaldo vs. hora del incidente), RTO real
   (hora de inicio vs. servicio restaurado), causa raíz y acciones correctivas. Si el RPO de 24 h no es
   suficiente, usar *binlog* para recuperación a un punto en el tiempo (ver §5).

### Recuperación a un punto en el tiempo con *binlog* (objetivo RPO 1 h)

MySQL 8.4 tiene *binlog* activado por defecto (`log_bin=ON`). Los archivos viven dentro del volumen
`mysql-data` (`/var/lib/mysql/binlog.*`). Para reducir el RPO a 1 h:

1. Copiar periódicamente (cada hora) los *binlogs* cerrados y el `mysql-bin.index` a un volumen/almacenamiento
   externo con `mysqlbinlog --read-from-remote-server` o copiando el volumen; documentar el último archivo
   copiado.
2. Ante un incidente: restaurar el último respaldo completo (`scripts/restore-mysql.sh`) y aplicar los
   *binlogs* posteriores con:

   ```bash
   mysqlbinlog --start-datetime='2026-12-19 07:15:00' --stop-datetime='2026-12-19 10:42:00' \
     /var/lib/mysql/binlog.000123 | mysql -u root -p <base_destino>
   ```

3. Repetir el simulacro de restauración al menos una vez al año incluyendo *binlogs*.

> Este procedimiento de PITR con *binlog* es operativo y debe ensayarse en staging antes de depender de él;
> el respaldo completo diario y su restauración verificada son la línea base obligatoria de RNF-17.

---

## 5. Copia externa (offsite)

Configurar `rclone` para el usuario del servicio y definir `BACKUP_OFFSITE_TARGET` en
`infra/env/staging.env` o `/etc/fadespace/backup.env`:

```bash
rclone config            # crear remoto, p.ej. "s3" o "b2"
rclone lsd s3:fadespace-backups
```

El script falla si `BACKUP_OFFSITE_TARGET` está definido y `rclone` no está instalado. Alternativa con
`rsync` a otro servidor:

```bash
rsync -az --delete /var/backups/fadespace/staging/ backup@host:/srv/backups/fadespace/staging/
```

Verificar trimestralmente que la copia externa se puede descargar y que su `.sha256` valida.

---

## 6. Diagnóstico

| Síntoma | Causa probable / acción |
|---|---|
| `No existe infra/env/staging.env` | Ejecutar como usuario `fadespace` desde `/opt/fadespace` o definir `ENV_FILE`. |
| `mysqldump: Access denied` | `DB_ROOT_PASSWORD` incorrecto en el env file o contenedor `mysql` caído (`docker compose ps`). |
| `El volcado quedó vacío` | Base inexistente o error de permisos; revisar `DB_DATABASE` y logs de MySQL. |
| `sha256sum -c` falla | Archivo alterado/truncado; descartar y usar el respaldo anterior o la copia externa. |
| El simulacro encuentra diferencias | Revisar que no haya escrituras concurrentes durante el respaldo (el simulacro puede ejecutarse en horario de bajo tráfico; `--single-transaction` da consistencia InnoDB). |
| Disco lleno | Reducir `BACKUP_RETENTION_DAYS` solo si se cumple el mínimo de 30 días de RNF-17 o ampliar el volumen. |
| `rclone: command not found` | Instalar rclone o vaciar `BACKUP_OFFSITE_TARGET` si aún no hay copia externa (no recomendado en producción). |
