# FadeSpace

Monorepo de FadeSpace: API y dashboard (Laravel), app del barbero (Flutter) y página de reserva del cliente
(Blade/Alpine), más la documentación de especificación, plan, tareas y decisiones de arquitectura.

> **Estado (2026-12-27):** F0 cerrada en G2 el 2026-11-17 y **validada en entorno real** (T-100). **E-02
> (multi-tenancy e identidad)** cerrada el 2026-11-23, **E-03 (catálogo, horarios y configuración)** el
> 2026-12-02, **E-04 (reserva Zero-Login)** el 2026-12-04, **E-05 (dashboard administrativo)** el 2026-12-15,
> **E-06 (página de reserva)** el 2026-12-17 con T-164 parcial, **E-07 (release F1)** el 2026-12-19 con
> T-170/T-172 parciales y **E-08 (tiempo real con Reverb)** implementada y verificada en local el 2026-12-25.
> F1 sigue en curso: faltan la firma humana de G3 y el *staging* público. Los cambios de E-06, E-07, E-08 y el
> resumen integral ya están fusionados en `main` mediante el PR #4 (2026-12-27).
> La lista única de **decisiones humanas abiertas (D-01…D-11)** y **pendientes técnicos (P-01…P-15)** está en
> [`docs/05-decisiones-y-pendientes.md`](docs/05-decisiones-y-pendientes.md); los informes por épica, en
> [`docs/status/`](docs/status/).

## Estructura

```
backend/                 Laravel 13 (API /api/v1, Livewire, Reverb, Blade/Alpine de reserva)
  app/{Domain,Application,Infrastructure,Http,Console,Livewire}
  resources/{views/booking,js/booking,css}   Página pública /reservar y /mi-cita
  tests/{Architecture,Feature,Unit,Integration,Load,e2e}
infra/                   Docker (PHP-FPM, Nginx), env de staging, Supervisor, systemd, GitHub
mobile/                  Monorepo Flutter (Melos + pub workspaces)
  apps/barber_app        App del barbero (Modo Silla)
  packages/              fadespace_core · fadespace_api · fadespace_realtime · fadespace_ui
scripts/                 deploy-staging.sh, renew-tls.sh, backup/restore/verify de MySQL
docs/                    Constitución, spec, plan, tareas, trazabilidad, ADR, runbooks, decisiones y pendientes
spikes/                  Evidencia reproducible de los spikes T-008 y T-009
.github/workflows/ci.yml Pipeline de integración continua (backend, booking-web, mobile, infra)
compose.yaml             Stack local (PHP-FPM, Nginx, MySQL 8, Redis 7, Mailpit, Reverb)
compose.staging.yaml     Stack de staging/producción (Nginx TLS, MySQL, Redis, Reverb, scheduler)
```

## Requisitos

| Herramienta | Versión | Nota |
|---|---|---|
| PHP | 8.4 | `composer.json` exige `^8.4` (Pest 5). |
| Composer | 2.x | |
| Node.js | 20+ | Solo para *assets* del backend y herramientas de medición. |
| Flutter | 3.50 (Dart 3.14) | |
| Docker + Docker Compose | opcional | Necesario para `compose.yaml`. |

## Backend

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
composer quality        # Pint --test + Larastan 8 + composer audit + Pest
```

Servicios: `composer dev` levanta API, colas, logs y Vite. Endpoint de salud: `GET /api/v1/health`.

Rutas web (tenant resuelto por `Host`): `/reservar` y `/mi-cita` (públicas) y el dashboard
`/login`, `/dashboard`, `/agenda`, `/barberos`, `/servicios`, `/horarios`, `/configuracion`,
`/auditoria` (solo administrador).

Tiempo real (Reverb, E-08):

```bash
php artisan reverb:start                              # servidor WebSocket local (o servicio `reverb` de Compose)
php artisan realtime:display-token <tenant-uuid|dominio> --name="TV sala"   # emite un display token fsd_...
php artisan realtime:probe --count=40 --interval=200  # eventos sintéticos para medir latencia
```

Canales y contrato en [`docs/01-spec.md`](docs/01-spec.md) §8.13; operación en
[`docs/runbooks/realtime-monitoring.md`](docs/runbooks/realtime-monitoring.md).

## Móvil

```bash
cd mobile
flutter pub get                      # resuelve todo el workspace
dart pub global activate melos 8.10.1
melos list                           # 5 paquetes
melos exec --dir-exists=test -- flutter test
flutter analyze
```

Generación de textos (`es` / `es_CO`): `cd mobile/apps/barber_app && flutter gen-l10n`.

## Stack local con Docker

```bash
docker compose up -d --build
docker compose exec app php artisan migrate --seed
```

- API: <http://localhost:8000>
- Mailpit: <http://localhost:8025>
- Reverb (WebSocket): `ws://localhost:8080`

## Documentación

| Documento | Contenido |
|---|---|
| [`docs/00-constitucion.md`](docs/00-constitucion.md) | Principios no negociables, reglas de capas y puertas de aprobación. |
| [`docs/01-spec.md`](docs/01-spec.md) | Requisitos funcionales, no funcionales, modelo de datos y escenarios. |
| [`docs/02-plan.md`](docs/02-plan.md) | Arquitectura, fases, riesgos y tabla de ADR. |
| [`docs/03-tasks.md`](docs/03-tasks.md) | Tareas por épica y fase con criterios de salida. |
| [`docs/04-traceability.md`](docs/04-traceability.md) | Matriz requisito → módulo → prueba → estado. |
| [`docs/adr/`](docs/adr/README.md) | Decisiones de arquitectura y su evidencia. |
| [`docs/05-decisiones-y-pendientes.md`](docs/05-decisiones-y-pendientes.md) | **Registro único:** decisiones manuales abiertas (D-01…D-11), pendientes técnicos (P-01…P-15) y criterio para abrir el siguiente sprint. |
| [`docs/resumen/resumen-fadespace.md`](docs/resumen/resumen-fadespace.md) | Resumen integral de consulta del proyecto (no es fuente de verdad). |
| [`docs/ci.md`](docs/ci.md) | Pipeline, calidad obligatoria y protección de ramas. |
| [`docs/runbooks/`](docs/runbooks/) | Operación: despliegue a staging, respaldo/restauración y monitoreo de tiempo real. |
| [`docs/status/`](docs/status/) | Informes de cierre E-01…E-08 con evidencia, límites y pendientes. |

## Licencia

Propietario — Bloxysoft. Todos los derechos reservados.
