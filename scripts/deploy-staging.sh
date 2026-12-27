#!/usr/bin/env bash
# Despliegue reproducible a staging/producción sobre un VPS con Docker + Compose (ADR-009, T-170).
#
# Requisitos en el servidor: Docker Engine, Docker Compose v2 (>= 2.20), git, curl,
# DNS del dominio apuntando al VPS y puertos 80/443 accesibles.
#
# Variables opcionales:
#   ENV_FILE           (infra/env/staging.env)
#   COMPOSE_FILE       (compose.staging.yaml)
#   APP_IMAGE_TAG      (SHA corto de git o fecha UTC)
#   FORCE_CERTBOT=1    fuerza una nueva emisión del certificado
#   SKIP_CERTBOT=1     no emite certificado real (deja el autofirmado temporal)
#   SKIP_HEALTHCHECK=1 omite la comprobación HTTPS final
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
COMPOSE_FILE="${COMPOSE_FILE:-$ROOT_DIR/compose.staging.yaml}"
ENV_FILE="${ENV_FILE:-$ROOT_DIR/infra/env/staging.env}"
CERTBOT_CONF_VOLUME="${CERTBOT_CONF_VOLUME:-fadespace-staging_certbot-conf}"

log() { printf '[deploy-staging] %s\n' "$*" >&2; }
fail() { printf '[deploy-staging] ERROR: %s\n' "$*" >&2; exit 1; }

[[ -f "$ENV_FILE" ]] || fail "No existe $ENV_FILE. Copia infra/env/staging.env.example y completa los valores."
[[ -f "$COMPOSE_FILE" ]] || fail "No existe $COMPOSE_FILE."

set -a
# shellcheck disable=SC1090
source "$ENV_FILE"
set +a

for required in STAGING_DOMAIN LETSENCRYPT_EMAIL APP_KEY DB_DATABASE DB_USERNAME DB_PASSWORD DB_ROOT_PASSWORD REDIS_PASSWORD REVERB_APP_ID REVERB_APP_KEY REVERB_APP_SECRET; do
    [[ -n "${!required:-}" ]] || fail "Falta la variable obligatoria $required en $ENV_FILE."
done

case "$APP_KEY" in
    *cambia-esta*|*change-me*) fail "APP_KEY conserva un valor de ejemplo." ;;
esac
case "$DB_PASSWORD$DB_ROOT_PASSWORD$REDIS_PASSWORD$REVERB_APP_KEY$REVERB_APP_SECRET" in
    *cambia-esta*|*change-me*) fail "Hay contraseñas o claves de ejemplo (cambia-esta-...) en $ENV_FILE." ;;
esac

# OTP por SMS en staging/producción (ADR-006, D-04): nunca desplegar con el canal `log`.
OTP_CHANNEL="${BOOKING_OTP_CHANNEL:-sms}"
case "$OTP_CHANNEL" in
    sms)
        for required in TWILIO_ACCOUNT_SID TWILIO_AUTH_TOKEN TWILIO_FROM; do
            [[ -n "${!required:-}" ]] || fail "Falta la variable obligatoria $required en $ENV_FILE (BOOKING_OTP_CHANNEL=sms)."
        done
        case "$TWILIO_ACCOUNT_SID$TWILIO_AUTH_TOKEN$TWILIO_FROM" in
            *cambia-esta*|*change-me*) fail "Hay credenciales Twilio de ejemplo (cambia-esta-...) en $ENV_FILE." ;;
        esac
        ;;
    *)
        fail "BOOKING_OTP_CHANNEL=$OTP_CHANNEL no es válido en staging: usa 'sms' con credenciales reales de Twilio."
        ;;
esac
export BOOKING_OTP_CHANNEL="$OTP_CHANNEL"

if [[ "${BOOKING_OTP_DEBUG:-false}" == "true" ]]; then
    fail "BOOKING_OTP_DEBUG=true no está permitido en staging (expone el código OTP)."
fi

export APP_IMAGE_TAG="${APP_IMAGE_TAG:-$(git -C "$ROOT_DIR" rev-parse --short HEAD 2>/dev/null || date -u +%Y%m%d%H%M%S)}"
log "Imagen a desplegar: $APP_IMAGE_TAG (dominio $STAGING_DOMAIN)"

compose() {
    docker compose --env-file "$ENV_FILE" -f "$COMPOSE_FILE" "$@"
}

command -v docker >/dev/null 2>&1 || fail "docker no está instalado."
docker compose version >/dev/null 2>&1 || fail "docker compose v2 no está disponible."

log "Validando configuración de Compose..."
compose config --quiet

log "Construyendo imágenes de app y nginx..."
compose build app nginx

log "Levantando MySQL y Redis (red interna, sin puertos publicados)..."
compose up -d --wait mysql redis

log "Levantando app y scheduler..."
compose up -d --wait app scheduler

REVERB_REPLICAS="${REVERB_REPLICAS:-1}"
log "Levantando Reverb (réplicas: $REVERB_REPLICAS, escalado con Redis)..."
compose up -d --wait --scale "reverb=$REVERB_REPLICAS" reverb

log "Aplicando migraciones y optimizando cachés de Laravel..."
compose exec -T app php artisan migrate --force
compose exec -T app php artisan optimize

cert_exists() {
    compose run --rm --no-deps --entrypoint sh certbot -c \
        "test -f /etc/letsencrypt/live/$STAGING_DOMAIN/fullchain.pem" >/dev/null 2>&1
}

bootstrap_certificate() {
    log "Generando certificado autofirmado temporal para el primer arranque de Nginx..."
    docker run --rm -v "${CERTBOT_CONF_VOLUME}:/etc/letsencrypt" alpine:3.20 sh -c "
        set -e
        apk add --no-cache openssl >/dev/null
        mkdir -p /etc/letsencrypt/live/$STAGING_DOMAIN
        openssl req -x509 -nodes -newkey rsa:2048 -days 1 \
            -keyout /etc/letsencrypt/live/$STAGING_DOMAIN/privkey.pem \
            -out /etc/letsencrypt/live/$STAGING_DOMAIN/fullchain.pem \
            -subj '/CN=$STAGING_DOMAIN' >/dev/null 2>&1
    "
}

NEED_REAL_CERT=0

if [[ "${FORCE_CERTBOT:-0}" == "1" ]]; then
    NEED_REAL_CERT=1
    if ! cert_exists; then
        bootstrap_certificate
    fi
elif ! cert_exists; then
    NEED_REAL_CERT=1
    bootstrap_certificate
fi

log "Levantando Nginx..."
compose up -d --wait nginx

if [[ "$NEED_REAL_CERT" == "1" && "${SKIP_CERTBOT:-0}" != "1" ]]; then
    log "Solicitando certificado de Let's Encrypt por reto webroot..."
    CERTBOT_ARGS=(
        certonly --webroot -w /var/www/certbot
        --cert-name "$STAGING_DOMAIN" -d "$STAGING_DOMAIN"
        --email "$LETSENCRYPT_EMAIL" --agree-tos --no-eff-email
        --non-interactive --force-renewal
    )
    if [[ "${LETSENCRYPT_STAGING:-0}" == "1" ]]; then
        CERTBOT_ARGS+=(--staging)
    fi
    compose run --rm --no-deps certbot "${CERTBOT_ARGS[@]}"
    compose exec -T nginx nginx -t
    compose exec -T nginx nginx -s reload
elif [[ "${SKIP_CERTBOT:-0}" == "1" ]]; then
    log "SKIP_CERTBOT=1: se conserva el certificado actual (posiblemente autofirmado)."
else
    log "Certificado existente para $STAGING_DOMAIN; no se solicita uno nuevo."
fi

if [[ "${SKIP_HEALTHCHECK:-0}" != "1" ]]; then
    CURL_FLAGS=(-fsS --max-time 10)
    if [[ "${LETSENCRYPT_STAGING:-0}" == "1" || "${SKIP_CERTBOT:-0}" == "1" ]]; then
        CURL_FLAGS+=(-k)
    fi

    log "Comprobando salud HTTPS en https://$STAGING_DOMAIN/api/v1/health ..."
    HEALTHY=0
    for attempt in $(seq 1 10); do
        if curl "${CURL_FLAGS[@]}" "https://$STAGING_DOMAIN/api/v1/health" >/dev/null 2>&1; then
            HEALTHY=1
            break
        fi
        sleep 2
    done

    if [[ "$HEALTHY" != "1" ]]; then
        compose ps >&2 || true
        fail "El healthcheck HTTPS no respondió tras 10 intentos."
    fi
fi

log "Despliegue completado: https://$STAGING_DOMAIN (imagen $APP_IMAGE_TAG)."
