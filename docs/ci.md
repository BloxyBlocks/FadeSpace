# Integración continua y protección de ramas

**Estado:** pipeline **ejecutado en verde** en `BloxyBlocks/FadeSpace` (run `44215818457`, 2026-11-17) y protección de
`main` **aplicada y verificada** por API. Ver `docs/status/E-01-report.md` §10.
**Actualización (2026-12-27):** el PR #4 ejecutó los 4 jobs en verde (run `52164699638`), `main` tiene la
protección reaplicada con los 4 checks obligatorios y el PR se **fusionó con *squash*** en `main` (`46d6953`);
D-06 y P-01 quedan cerrados.

## 1. Pipeline

Archivo: [`.github/workflows/ci.yml`](../.github/workflows/ci.yml). Se dispara en `push` y `pull_request` contra
`main`, con `concurrency` por referencia y `permissions: contents: read`.

| Job | Comando efectivo | Qué garantiza |
|---|---|---|
| `backend` | `composer lint` → `composer analyse` → `composer audit` → `composer test` | PSR-12 (Pint), Larastan nivel 8, dependencias sin vulnerabilidades conocidas, suite Pest (incluye pruebas de arquitectura). |
| `booking-web` | `npm ci` → `npm run build` → `npm run test:e2e` → `npm run lighthouse` | Build Vite del embudo Blade/Alpine, E2E Playwright sobre Chromium móvil (incluye reserva recurrente ≤ 15 s) y presupuesto Lighthouse CI (≤ 250 KB y TTI ≤ 3 s en 3G rápida). |
| `mobile` | `dart format --output=none --set-exit-if-changed .` → `flutter analyze` → `dart run melos exec --dir-exists=test -- flutter test` | Formato, `very_good_analysis` y pruebas de la app del barbero y los 4 paquetes. |
| `infra` | `docker compose config --quiet` → `docker compose --env-file infra/env/staging.env -f compose.staging.yaml config --quiet` → `bash -n scripts/*.sh` | Valida el `compose.yaml` local, el `compose.staging.yaml` de staging con la plantilla `infra/env/staging.env.example` (sin secretos reales) y la sintaxis de los scripts de despliegue, TLS y respaldo. No despliega ni publica puertos. |

Versiones fijadas: PHP **8.4** (extensiones `bcmath, intl, pdo_mysql, pdo_sqlite, sodium, sqlite3, zip`), Node
**24**, `@playwright/test` **1.66.0**, `@lhci/cli` **0.17.0**, `alpinejs` **3.17.6**, Flutter **3.50.0** (`stable`),
Melos **8.10.1**, Composer 2.

Decisiones del pipeline:

- **Un solo job por tecnología**: el feedback llega en ~2-3 min por job en lugar de encadenar etapas.
- **`composer audit` antes de las pruebas**: una dependencia vulnerable invalida el *merge* aunque los tests pasen.
- **`--dir-exists=test`**: los paquetes sin carpeta `test/` no rompen `melos exec`.
- **Caché de Composer** por `composer.lock` y caché de Flutter gestionada por `subosito/flutter-action`.
- **Sin secretos**: ningún job necesita credenciales; las pruebas usan SQLite y `array` (ver `phpunit.xml`).
- **Servidor aislado para navegador**: `booking-web` levanta `scripts/e2e-server.mjs` en el puerto 8123 con
  SQLite propio (`database/e2e.sqlite`), `migrate:fresh --seed`, caché/sesión de archivo y `BOOKING_OTP_DEBUG=true`;
  el host `demo.fadespace.test` se mapea a `127.0.0.1` con `--host-resolver-rules` (sin tocar `hosts`). El paso de
  Lighthouse reutiliza el Chromium de Playwright mediante `CHROME_PATH`.

## 2. Equivalentes locales

```bash
# Backend
cd backend && composer quality

# Móvil (melos está en dev_dependencies del workspace)
cd mobile && dart format --output=none --set-exit-if-changed . \
  && flutter analyze \
  && dart run melos exec --dir-exists=test -- flutter test

# Reserva web (Vite, Playwright E2E y Lighthouse CI)
cd backend
npm ci
npm run build
npx playwright install chromium
npm run test:e2e
npm run lighthouse

# Infra
docker compose config --quiet
cp infra/env/staging.env.example infra/env/staging.env
docker compose --env-file infra/env/staging.env -f compose.staging.yaml config --quiet
rm -f infra/env/staging.env
bash -n scripts/*.sh
```

`composer quality` = `pint --test` + `phpstan analyse --level 8` + `composer security` (que ejecuta
`composer audit --locked`) + `php artisan test`.

En Windows, si el `php` por defecto no es 8.4, exportar `PHP_BINARY` apuntando al binario de PHP 8.4 antes de
`npm run test:e2e`/`npm run lighthouse` (el servidor E2E y las migraciones lo usan). Lighthouse usa el Chrome del
sistema si existe; en CI se fija `CHROME_PATH` al Chromium de Playwright. El `.env` local es opcional: el script
E2E lo crea a partir de `.env.example` si falta.

## 3. Protección de ramas (`main`)

El *merge* a `main` debe exigir:

1. *Pull request* con descarte de aprobaciones obsoletas. **Aprobaciones requeridas: 0** mientras el repositorio tenga
   un solo *maintainer*: GitHub no permite aprobar el propio PR y `enforce_admins` impide saltarse la regla, así que
   exigir 1 aprobación bloquearía todos los *merges*. Por el mismo motivo, `require_last_push_approval` está en
   `false` (exigiría que otra persona aprobara el último *push*). Se elevará a **1** aprobación y se activará esa
   regla al incorporar un segundo colaborador.
2. Todos los *status checks* del pipeline en verde, con la rama actualizada respecto a `main` (*strict*).
3. Conversaciones resueltas.
4. Prohibido el *force push* y el borrado de la rama.
5. Reglas aplicadas también a administradores.
6. Historial lineal (*squash* o *rebase*), sin *merge commits*.

### Aplicación

Con `gh` autenticado y el repositorio ya creado:

```powershell
pwsh ./scripts/apply-branch-protection.ps1 -Repository "<owner>/<repo>"
```

El script envía [`infra/github/branch-protection.json`](../infra/github/branch-protection.json) a
`PUT /repos/{owner}/{repo}/branches/main/protection` y luego verifica el resultado con
`GET .../branches/main/protection`. Requiere permisos de administrador del repositorio.

> **E-06 (2026-12-17):** el JSON incluye un cuarto check obligatorio,
> `Reserva web (Vite, Playwright E2E, Lighthouse CI)`. La protección remota aplicada en T-100 conserva los 3 checks
> anteriores hasta volver a ejecutar `apply-branch-protection.ps1` con permisos de administrador; hacerlo tras el
> primer *push* que confirme el job `booking-web` en GitHub Actions.

> **E-07 (2026-12-19):** el job `infra` valida también `compose.staging.yaml` con la plantilla de entorno y la
> sintaxis de `scripts/*.sh`. El despliegue real a *staging* es manual mediante
> `scripts/deploy-staging.sh` y el runbook `docs/runbooks/deployment-staging.md` (no se ejecuta en CI ni usa
> secretos). El nombre del job no cambia, por lo que los checks obligatorios existentes siguen siendo válidos.

> **Actualización (2026-12-27) — PR #4 fusionado:** los cambios de E-06, E-07 y E-08 (incluidos el paquete
> `fadespace_realtime`, `deploy-staging.sh` con la validación OTP/Twilio y `lighthouserc.cjs` con
> `--no-sandbox --disable-dev-shm-usage` para Chromium en Actions), junto con el resumen integral, se publicaron
> en la rama `feature/f1-e06-e08` (PR #4). El CI remoto ejecutó los 4 jobs en verde —Backend, Reserva web
> (Playwright E2E + Lighthouse CI), Mobile e Infra— (run `52164699638`), la protección de `main` se reaplicó con
> los 4 checks obligatorios mediante `apply-branch-protection.ps1` y el PR #4 se **fusionó con *squash*** en
> `main` (`46d6953`). **D-06 y P-01 quedan cerrados.**

### Requisito previo

Los nombres de los *status checks* deben coincidir **exactamente** con los del workflow. Si se renombra un job,
hay que actualizar el JSON y volver a aplicar la protección; de lo contrario el *merge* queda bloqueado esperando
un check que nunca aparecerá.

## 4. Criterio de cierre de T-011

- [x] Workflow escrito con Pint, Larastan, Pest, `composer audit`, `flutter analyze` y `flutter test`.
- [x] Política de protección de ramas versionada (JSON + script).
- [x] Documentación de los checks y de su mantenimiento.
- [x] **T-100:** pipeline ejecutado en GitHub (verde) y protección real aplicada y verificada:
      3 checks obligatorios, *strict*, `enforce_admins`, sin *force push* ni borrado, historial lineal y
      conversaciones resueltas.
- [x] Verificar el primer *pull request* real bajo la política: PR **#1** y **#2** fusionados con *squash* y los
      3 checks en verde.
- [x] Pipeline de 4 jobs en verde en el PR #4 (2026-12-27) y *merge* con *squash* en `main` (`46d6953`).

## 5. Riesgos y mantenimiento

| Riesgo | Mitigación |
|---|---|
| Divergencia local↔CI (extensiones PHP, versión de Flutter) | Versiones fijadas; `composer.lock` y `pubspec.lock` versionados. |
| *Status checks* renombrados y *merge* bloqueado | El JSON es la fuente de verdad; el script reaplica y verifica. |
| CI lento por `flutter pub get` | Caché de `flutter-action`; Melos evita resolver por paquete. |
| Falso verde en móvil si un paquete no tiene `test/` | `melos exec` informa cuántos paquetes ejecutó; se revisa la salida. |
| Dependencias vulnerables | `composer audit` en cada *push*; alertas de Dependabot recomendadas al crear el repositorio. |
| Repositorio con un solo *maintainer* | Aprobaciones en 0 y `enforce_admins`; al añadir un segundo colaborador se sube a 1 y se reaplica el JSON. |
| Job `booking-web` nuevo sin primer run remoto | **Resuelto (2026-12-27):** ejecutado en verde en el PR #4 con `CHROME_PATH` al Chromium de Playwright y `--no-sandbox --disable-dev-shm-usage`; protección reaplicada con los 4 checks. |
| Dependencia externa en WebPageTest | La verificación con dispositivo real (T-164) queda pendiente del servicio/credenciales; Lighthouse CI cubre el presupuesto en cada PR. |
