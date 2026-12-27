#!/usr/bin/env bash
# Renovación de certificados de Let's Encrypt para staging/producción (ADR-009, T-170).
# Pensado para ejecutarse dos veces al día desde systemd o cron; certbot renew
# no hace nada si el certificado aún no está dentro de la ventana de renovación.
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
COMPOSE_FILE="${COMPOSE_FILE:-$ROOT_DIR/compose.staging.yaml}"
ENV_FILE="${ENV_FILE:-$ROOT_DIR/infra/env/staging.env}"

[[ -f "$ENV_FILE" ]] || { echo "[renew-tls] ERROR: no existe $ENV_FILE" >&2; exit 1; }

set -a
# shellcheck disable=SC1090
source "$ENV_FILE"
set +a

compose() {
    docker compose --env-file "$ENV_FILE" -f "$COMPOSE_FILE" "$@"
}

compose run --rm --no-deps certbot renew --webroot -w /var/www/certbot --quiet
compose exec -T nginx nginx -t
compose exec -T nginx nginx -s reload
echo "[renew-tls] Certificados revisados y Nginx recargado."
