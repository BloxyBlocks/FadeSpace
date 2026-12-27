#!/usr/bin/env bash
# Restauración de un respaldo de MySQL en una base destino explícita (ADR-009, RNF-17, T-170).
#
# Uso: scripts/restore-mysql.sh <archivo.sql.gz> <base_destino>
#
# La base destino debe existir (o crearse con RESTORE_CREATE_DATABASE=1). El
# script verifica el .sha256 adyacente y gzip -t antes de conectarse a MySQL.
# Nunca deduce la base destino a partir del respaldo para evitar sobrescrituras
# accidentales.
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BACKUP_MODE="${BACKUP_MODE:-docker}"
ENV_FILE="${ENV_FILE:-$ROOT_DIR/infra/env/staging.env}"
COMPOSE_FILE="${COMPOSE_FILE:-$ROOT_DIR/compose.staging.yaml}"
MYSQL_SERVICE="${MYSQL_SERVICE:-mysql}"
RESTORE_CREATE_DATABASE="${RESTORE_CREATE_DATABASE:-0}"

log() { printf '[restore-mysql] %s\n' "$*" >&2; }
fail() { printf '[restore-mysql] ERROR: %s\n' "$*" >&2; exit 1; }

if [[ $# -ne 2 ]]; then
    fail "Uso: $0 <archivo.sql.gz> <base_destino>"
fi

BACKUP_FILE="$1"
TARGET_DB="$2"

[[ -f "$BACKUP_FILE" ]] || fail "No existe el archivo $BACKUP_FILE."
[[ "$TARGET_DB" =~ ^[A-Za-z0-9_]+$ ]] || fail "La base destino solo admite letras, números y guion bajo."
[[ -f "${BACKUP_FILE}.sha256" ]] || fail "Falta ${BACKUP_FILE}.sha256; no se restaura un respaldo sin verificar (define ALLOW_UNVERIFIED=1 para forzar)."

if [[ "${ALLOW_UNVERIFIED:-0}" != "1" ]]; then
    log "Verificando SHA-256 de $(basename "$BACKUP_FILE")..."
    (
        cd "$(dirname "$BACKUP_FILE")"
        sha256sum -c "$(basename "$BACKUP_FILE").sha256" >&2
    ) || fail "La verificación SHA-256 falló."
fi

gzip -t "$BACKUP_FILE" || fail "El archivo gzip está corrupto."

if [[ "$BACKUP_MODE" == "docker" ]]; then
    [[ -f "$ENV_FILE" ]] || fail "No existe $ENV_FILE."
    set -a
    # shellcheck disable=SC1090
    source "$ENV_FILE"
    set +a

    [[ -n "${DB_ROOT_PASSWORD:-}" ]] || fail "Falta DB_ROOT_PASSWORD en $ENV_FILE."

    compose() {
        docker compose --env-file "$ENV_FILE" -f "$COMPOSE_FILE" "$@"
    }

    run_mysql() {
        compose exec -T -e MYSQL_PWD="$DB_ROOT_PASSWORD" "$MYSQL_SERVICE" \
            sh -c 'exec mysql -uroot -h 127.0.0.1 --default-character-set=utf8mb4 "$@"' sh "$@"
    }
elif [[ "$BACKUP_MODE" == "native" ]]; then
    DB_HOST="${DB_HOST:-127.0.0.1}"
    DB_PORT="${DB_PORT:-3306}"
    DB_USERNAME="${DB_USERNAME:-root}"
    DB_PASSWORD="${DB_PASSWORD:-}"
    MYSQL_BIN="${MYSQL_BIN:-mysql}"

    run_mysql() {
        MYSQL_PWD="$DB_PASSWORD" "$MYSQL_BIN" -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USERNAME" --default-character-set=utf8mb4 "$@"
    }
else
    fail "BACKUP_MODE no soportado: $BACKUP_MODE (usa docker o native)."
fi

if [[ "$RESTORE_CREATE_DATABASE" == "1" ]]; then
    log "Creando base destino '$TARGET_DB' si no existe..."
    printf 'CREATE DATABASE IF NOT EXISTS `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\n' "$TARGET_DB" | run_mysql >&2
fi

log "Restaurando $(basename "$BACKUP_FILE") en '$TARGET_DB' (modo $BACKUP_MODE)..."
gzip -dc "$BACKUP_FILE" | run_mysql "$TARGET_DB"

log "Restauración completada en '$TARGET_DB'."
