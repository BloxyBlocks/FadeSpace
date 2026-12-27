# syntax=docker/dockerfile:1.7

# ---------- assets: mismo build Vite que la imagen PHP ----------
FROM node:24-bookworm-slim AS assets

WORKDIR /app

COPY backend/package.json backend/package-lock.json ./
RUN npm ci --no-audit --no-fund

COPY backend/ ./
RUN npm run build

# ---------- production: Nginx con plantilla TLS para staging ----------
FROM nginx:1.27-alpine AS production

RUN rm -f /etc/nginx/conf.d/default.conf

COPY infra/docker/nginx/templates/staging.conf.template /etc/nginx/templates/default.conf.template
COPY backend/public /var/www/html/public
COPY --from=assets /app/public/build /var/www/html/public/build

# La entrada oficial de nginx procesa /etc/nginx/templates/*.template con
# envsubst usando las variables definidas en el contenedor (STAGING_DOMAIN).
