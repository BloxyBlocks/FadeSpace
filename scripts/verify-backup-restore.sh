#!/usr/bin/env bash
# Simulacro automatizado de respaldo y restauración de MySQL (RNF-17, C-15, T-170).
#
# Encadena:
#   1. Respaldo con scripts/backup-mysql.sh (o usa BACKUP_FILE si se define).
#   2. Creación de una base temporal desechable.
#   3. Restauración con scripts/restore-mysql.sh (que verifica SHA-256 y gzip).
#   4. Comparación de tablas, conteos de filas y CHECKSUM TABLE entre origen y copia.
#   5. Limpieza de la base temporal (incluso ante error).
#
# Soporta BACKUP_MODE=docker (staging) y BACKUP_MODE=native (validación local).
# Variables relevantes: BACKUP_DIR, BACKUP_FILE, RESTORE_TEST_DATABASE,
# ENV_FILE, COMPOSE_FILE, DB_* (modo native), MYSQL_BIN, MYSQLDUMP_BIN.
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BACKUP_MODE="${BACKUP_MODE:-docker}"
BACKUP_DIR="${BACKUP_DIR:-$ROOT_DIR/backups}"
ENV_FILE="${ENV_FILE:-$ROOT_DIR/infra/env/staging.env}"
COMPOSE_FILE="${COMPOSE_FILE:-$ROOT_DIR/compose.staging.yaml}"
MYSQL_SERVICE="${MYSQL_SERVICE:-mysql}"
BACKUP_FILE="${BACKUP_FILE:-}"

log() { printf '[verify-backup-restore] %s\n' "$*" >&2; }
fail() { printf '[verify-backup-restore] ERROR: %s\n' "$*" >&2; exit 1; }

if [[ "$BACKUP_MODE" == "docker" ]]; then
    [[ -f "$ENV_FILE" ]] || fail "No existe $ENV_FILE."
    set -a
    # shellcheck disable=SC1090
    source "$ENV_FILE"
    set +a

    [[ -n "${DB_DATABASE:-}" ]] || fail "Falta DB_DATABASE en $ENV_FILE."
    [[ -n "${DB_ROOT_PASSWORD:-}" ]] || fail "Falta DB_ROOT_PASSWORD en $ENV_FILE."

    compose() {
        docker compose --env-file "$ENV_FILE" -f "$COMPOSE_FILE" "$@"
    }

    run_mysql() {
        compose exec -T -e MYSQL_PWD="$DB_ROOT_PASSWORD" "$MYSQL_SERVICE" \
            sh -c 'exec mysql -uroot -h 127.0.0.1 --default-character-set=utf8mb4 "$@"' sh "$@"
    }
elif [[ "$BACKUP_MODE" == "native" ]]; then
    DB_DATABASE="${DB_DATABASE:-}"
    DB_HOST="${DB_HOST:-127.0.0.1}"
    DB_PORT="${DB_PORT:-3306}"
    DB_USERNAME="${DB_USERNAME:-root}"
    DB_PASSWORD="${DB_PASSWORD:-}"
    MYSQL_BIN="${MYSQL_BIN:-mysql}"
    MYSQLDUMP_BIN="${MYSQLDUMP_BIN:-mysqldump}"

    [[ -n "$DB_DATABASE" ]] || fail "Falta DB_DATABASE para modo native."

    run_mysql() {
        MYSQL_PWD="$DB_PASSWORD" "$MYSQL_BIN" -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USERNAME" --default-character-set=utf8mb4 "$@"
    }
else
    fail "BACKUP_MODE no soportado: $BACKUP_MODE (usa docker o native)."
fi

[[ "$DB_DATABASE" =~ ^[A-Za-z0-9_]+$ ]] || fail "DB_DATABASE contiene caracteres no permitidos."

export BACKUP_MODE BACKUP_DIR ENV_FILE COMPOSE_FILE MYSQL_SERVICE
export DB_HOST="${DB_HOST:-127.0.0.1}" DB_PORT="${DB_PORT:-3306}" DB_USERNAME="${DB_USERNAME:-root}"
export DB_PASSWORD="${DB_PASSWORD:-}" MYSQL_BIN="${MYSQL_BIN:-mysql}" MYSQLDUMP_BIN="${MYSQLDUMP_BIN:-mysqldump}"

if [[ -z "$BACKUP_FILE" ]]; then
    log "Ejecutando respaldo nuevo..."
    BACKUP_FILE="$(bash "$ROOT_DIR/scripts/backup-mysql.sh")"
fi

[[ -f "$BACKUP_FILE" ]] || fail "No existe el respaldo $BACKUP_FILE."

SCRATCH_DB="${RESTORE_TEST_DATABASE:-fadespace_restore_$(date -u +%Y%m%d%H%M%S)}"
[[ "$SCRATCH_DB" =~ ^[A-Za-z0-9_]+$ ]] || fail "RESTORE_TEST_DATABASE solo admite letras, números y guion bajo."
[[ "$SCRATCH_DB" != "$DB_DATABASE" ]] || fail "La base temporal no puede ser la base origen."

TABLES_CREATED=0
cleanup() {
    if [[ "$TABLES_CREATED" == "1" ]]; then
        run_mysql -e "DROP DATABASE IF EXISTS \`$SCRATCH_DB\`;" >/dev/null 2>&1 || true
    fi
}
trap cleanup EXIT

create_sql="CREATE DATABASE \`$SCRATCH_DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
printf '%s\n' "$create_sql" | run_mysql >&2
TABLES_CREATED=1

RESTORE_CREATE_DATABASE=0 bash "$ROOT_DIR/scripts/restore-mysql.sh" "$BACKUP_FILE" "$SCRATCH_DB"

tables_sql="SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA='$DB_DATABASE' AND TABLE_TYPE='BASE TABLE' ORDER BY TABLE_NAME;"
TABLES="$(run_mysql -N -B -e "$tables_sql" | tr -d '\r' | sed '/^$/d')"

[[ -n "$TABLES" ]] || fail "La base origen '$DB_DATABASE' no tiene tablas; el simulacro no es válido."

TABLE_COUNT=0
TOTAL_ROWS=0
MISMATCHES=0

while IFS= read -r table; do
    [[ -n "$table" ]] || continue
    TABLE_COUNT=$((TABLE_COUNT + 1))

    source_count="$(run_mysql -N -B -e "SELECT COUNT(*) FROM \`$DB_DATABASE\`.\`$table\`;" | tr -d '\r[:space:]')"
    restore_count="$(run_mysql -N -B -e "SELECT COUNT(*) FROM \`$SCRATCH_DB\`.\`$table\`;" | tr -d '\r[:space:]')"
    source_sum="$(run_mysql -N -B -e "CHECKSUM TABLE \`$DB_DATABASE\`.\`$table\`;" | tr -d '\r' | awk '{print $2}')"
    restore_sum="$(run_mysql -N -B -e "CHECKSUM TABLE \`$SCRATCH_DB\`.\`$table\`;" | tr -d '\r' | awk '{print $2}')"

    TOTAL_ROWS=$((TOTAL_ROWS + source_count))

    if [[ "$source_count" != "$restore_count" || "$source_sum" != "$restore_sum" ]]; then
        printf '[verify-backup-restore] MISMATCH tabla=%s filas_origen=%s filas_restauradas=%s checksum_origen=%s checksum_restaurado=%s\n' \
            "$table" "$source_count" "$restore_count" "$source_sum" "$restore_sum" >&2
        MISMATCHES=$((MISMATCHES + 1))
    fi
done <<<"$TABLES"

if [[ "$MISMATCHES" -ne 0 ]]; then
    fail "El simulacro encontró $MISMATCHES tabla(s) con diferencias."
fi

SHA256="$(sha256sum "$BACKUP_FILE" | awk '{print $1}')"
BYTES="$(wc -c <"$BACKUP_FILE" | tr -d ' ')"

printf 'backup_mode=%s\n' "$BACKUP_MODE"
printf 'source_database=%s\n' "$DB_DATABASE"
printf 'restore_database=%s\n' "$SCRATCH_DB"
printf 'backup_file=%s\n' "$BACKUP_FILE"
printf 'backup_bytes=%s\n' "$BYTES"
printf 'backup_sha256=%s\n' "$SHA256"
printf 'tables_verified=%s\n' "$TABLE_COUNT"
printf 'rows_verified=%s\n' "$TOTAL_ROWS"
printf 'checksum_mismatches=%s\n' "$MISMATCHES"
printf 'result=OK\n'
