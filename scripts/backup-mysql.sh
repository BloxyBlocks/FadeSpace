#!/usr/bin/env bash
# Respaldo diario de MySQL con compresión gzip, integridad SHA-256, retención y
# copia externa opcional (ADR-009, RNF-17, T-170).
#
# Salida: por stdout solo imprime la ruta del archivo .sql.gz generado (para
# encadenarlo desde scripts/verify-backup-restore.sh). Los mensajes van a stderr.
#
# Modos:
#   BACKUP_MODE=docker (defecto): usa el servicio mysql de compose.staging.yaml
#     y carga credenciales desde ENV_FILE (infra/env/staging.env).
#   BACKUP_MODE=native: usa los binarios mysql/mysqldump locales indicados por
#     MYSQLDUMP_BIN (defecto: mysqldump) y las variables DB_* del entorno.
#
# Variables:
#   BACKUP_DIR              (./backups)
#   BACKUP_RETENTION_DAYS   (30)
#   BACKUP_OFFSITE_TARGET   (vacío; destino rclone, p.ej. s3:fadespace-backups/staging)
#   ENV_FILE / COMPOSE_FILE / MYSQL_SERVICE
#   DB_HOST / DB_PORT / DB_DATABASE / DB_USERNAME / DB_PASSWORD (modo native;
#     DB_USERNAME por defecto root, DB_PASSWORD vacío)
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
CALLER_RETENTION_DAYS="${BACKUP_RETENTION_DAYS:-}"
CALLER_OFFSITE_TARGET="${BACKUP_OFFSITE_TARGET:-}"
BACKUP_MODE="${BACKUP_MODE:-docker}"
BACKUP_DIR="${BACKUP_DIR:-$ROOT_DIR/backups}"
BACKUP_RETENTION_DAYS="${BACKUP_RETENTION_DAYS:-30}"
BACKUP_OFFSITE_TARGET="${BACKUP_OFFSITE_TARGET:-}"
ENV_FILE="${ENV_FILE:-$ROOT_DIR/infra/env/staging.env}"
COMPOSE_FILE="${COMPOSE_FILE:-$ROOT_DIR/compose.staging.yaml}"
MYSQL_SERVICE="${MYSQL_SERVICE:-mysql}"

log() { printf '[backup-mysql] %s\n' "$*" >&2; }
fail() { printf '[backup-mysql] ERROR: %s\n' "$*" >&2; exit 1; }

if [[ "$BACKUP_MODE" == "docker" ]]; then
    [[ -f "$ENV_FILE" ]] || fail "No existe $ENV_FILE."
    set -a
    # shellcheck disable=SC1090
    source "$ENV_FILE"
    set +a

    # Los valores pasados explícitamente por el entorno prevalecen sobre el env file.
    if [[ -n "$CALLER_RETENTION_DAYS" ]]; then
        BACKUP_RETENTION_DAYS="$CALLER_RETENTION_DAYS"
    fi
    if [[ -n "$CALLER_OFFSITE_TARGET" ]]; then
        BACKUP_OFFSITE_TARGET="$CALLER_OFFSITE_TARGET"
    fi

    [[ -n "${DB_DATABASE:-}" ]] || fail "Falta DB_DATABASE en $ENV_FILE."
    [[ -n "${DB_ROOT_PASSWORD:-}" ]] || fail "Falta DB_ROOT_PASSWORD en $ENV_FILE."
elif [[ "$BACKUP_MODE" == "native" ]]; then
    DB_DATABASE="${DB_DATABASE:-}"
    DB_USERNAME="${DB_USERNAME:-root}"
    DB_PASSWORD="${DB_PASSWORD:-}"
    DB_HOST="${DB_HOST:-127.0.0.1}"
    DB_PORT="${DB_PORT:-3306}"
    MYSQLDUMP_BIN="${MYSQLDUMP_BIN:-mysqldump}"
    [[ -n "$DB_DATABASE" ]] || fail "Falta DB_DATABASE para modo native."
else
    fail "BACKUP_MODE no soportado: $BACKUP_MODE (usa docker o native)."
fi

[[ "$BACKUP_RETENTION_DAYS" =~ ^[0-9]+$ ]] || fail "BACKUP_RETENTION_DAYS debe ser un entero positivo."
[[ "$BACKUP_RETENTION_DAYS" -ge 1 ]] || fail "BACKUP_RETENTION_DAYS debe ser >= 1."
[[ "$DB_DATABASE" =~ ^[A-Za-z0-9_]+$ ]] || fail "DB_DATABASE contiene caracteres no permitidos."

mkdir -p "$BACKUP_DIR"
umask 077

TIMESTAMP="$(date -u +%Y%m%dT%H%M%SZ)"
BASE_NAME="fadespace-${DB_DATABASE}-${TIMESTAMP}"
FINAL_FILE="$BACKUP_DIR/${BASE_NAME}.sql.gz"
TMP_FILE="$BACKUP_DIR/.${BASE_NAME}.sql.gz.tmp"

if [[ -e "$FINAL_FILE" ]]; then
    fail "Ya existe $FINAL_FILE; reintenta en un segundo."
fi

cleanup() {
    rm -f "$TMP_FILE"
}
trap cleanup EXIT

DUMP_OPTS=(
    --single-transaction
    --quick
    --routines
    --triggers
    --events
    --hex-blob
    --set-gtid-purged=OFF
    --no-tablespaces
    --default-character-set=utf8mb4
)

log "Respaldando base '$DB_DATABASE' en modo $BACKUP_MODE..."

if [[ "$BACKUP_MODE" == "docker" ]]; then
    compose() {
        docker compose --env-file "$ENV_FILE" -f "$COMPOSE_FILE" "$@"
    }
    compose exec -T -e MYSQL_PWD="$DB_ROOT_PASSWORD" "$MYSQL_SERVICE" \
        sh -c 'exec mysqldump -uroot -h 127.0.0.1 "$@"' sh \
        "${DUMP_OPTS[@]}" "$DB_DATABASE" \
        | gzip -9 >"$TMP_FILE"
else
    MYSQL_PWD="$DB_PASSWORD" "$MYSQLDUMP_BIN" \
        -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USERNAME" \
        "${DUMP_OPTS[@]}" "$DB_DATABASE" \
        | gzip -9 >"$TMP_FILE"
fi

[[ -s "$TMP_FILE" ]] || fail "El volcado quedó vacío."
gzip -t "$TMP_FILE" || fail "El archivo gzip generado no es válido."

mv "$TMP_FILE" "$FINAL_FILE"
trap - EXIT

(
    cd "$BACKUP_DIR"
    sha256sum "$(basename "$FINAL_FILE")" >"$(basename "$FINAL_FILE").sha256"
)

if [[ -n "$BACKUP_OFFSITE_TARGET" ]]; then
    command -v rclone >/dev/null 2>&1 || fail "BACKUP_OFFSITE_TARGET definido pero rclone no está instalado."
    log "Copiando respaldo a $BACKUP_OFFSITE_TARGET..."
    rclone copy "$FINAL_FILE" "$BACKUP_OFFSITE_TARGET"
    rclone copy "${FINAL_FILE}.sha256" "$BACKUP_OFFSITE_TARGET"
fi

log "Aplicando retención de $BACKUP_RETENTION_DAYS días..."
find "$BACKUP_DIR" -maxdepth 1 -type f \
    \( -name 'fadespace-*.sql.gz' -o -name 'fadespace-*.sql.gz.sha256' \) \
    -mtime +"$BACKUP_RETENTION_DAYS" -print -delete >&2 || true

BYTES="$(wc -c <"$FINAL_FILE" | tr -d ' ')"
log "Respaldo listo: $(basename "$FINAL_FILE") (${BYTES} bytes)."

printf '%s\n' "$FINAL_FILE"
