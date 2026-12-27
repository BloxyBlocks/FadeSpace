# Decisiones manuales y pendientes — FadeSpace

**Versión:** 1.1  
**Fecha:** 2026-12-27  
**Estado:** Registro único de decisiones humanas y cierres pendientes al terminar la implementación local de F1 y E-08.  
**Depende de:** `00-constitucion.md`, `01-spec.md`, `02-plan.md`, `03-tasks.md`, `04-traceability.md`, `adr/README.md`.

> **Regla:** este documento no cambia alcance ni aprueba puertas. Recoge lo que **sí o sí** debe decidir una
> persona para cerrar F1 y arrancar los sprints siguientes sin ambigüedades. Cuando una decisión se toma, se
> actualiza aquí, se registra en el `01-spec.md` §14 o en un ADR según C-17 y se marca la tarea correspondiente
> en `03-tasks.md`.

---

## 1. Foto actual (2026-12-27)

- **Implementación local:** F1 (E-01…E-07) y E-08 (tiempo real) están implementadas y verificadas en local;
  `composer quality` pasa con **Pint limpio, PHPStan nivel 8 sin errores, `composer audit --locked` sin avisos y
  Pest 243 pruebas / 1487 aserciones**. En móvil pasan `dart format` (sin cambios), `flutter analyze`
  y **35 pruebas** en los 5 paquetes/apps del workspace (incluidas las 16 de `fadespace_realtime`).
- **Seguridad:** el 2026-12-27 `composer audit` detectó avisos nuevos de `nesbot/carbon` (< 3.17.0); se actualizó
  `nesbot/carbon` **3.15.2 → 3.17.0** y `symfony/translation` **8.2.1 → 8.2.2**. La auditoría quedó limpia y la
  suite completa en verde.
- **Lo que NO está cerrado todavía** (y por eso no se puede decir que F1 esté oficialmente cerrada):
  1. La puerta **G3 de F1** no está firmada por una persona (T-172, `[~]`).
  2. **No existe entorno *staging* público** (T-170, `[~]`: falta VPS/DNS/TLS, `docker build`/`compose up`,
     Supervisor real, respaldos programados y monitoreo).
  3. **T-164** (`[~]`): falta la corrida WebPageTest en dispositivo real o una dispensa formal.
  4. **T-008** (`[~]`): falta validación en dispositivo real y medición en *staging*.
- **Repositorio:** E-06, E-07, E-08, el resumen integral y esta documentación se **fusionaron en `main`** mediante
  el **PR #4** con *squash* el 2026-12-27 (`46d6953`). El CI remoto ejecutó los 4 jobs en verde (Backend, Reserva
  web, Mobile e Infra; run `52164699638`) y la protección de `main` exige los 4 checks. **D-06 y P-01 quedan
  cerrados.**
- **Siguiente sprint natural:** E-09 (Motor de comisiones y transacciones) y/o E-10 (app del barbero). Ninguna
  tarea de E-09/E-10 depende de *staging*, pero el *release* F2 (E-12) sí depende de esas decisiones.

---

## 2. Decisiones manuales que hay que tomar

Cada decisión tiene un ID estable (`D-NN`). Ninguna la puede cerrar un agente sin autorización: requieren
dinero, credenciales, cuentas externas, firma de puerta o criterio de negocio.

| ID | Decisión | Qué desbloquea | Quién decide | Recomendación | Estado |
|---|---|---|---|---|---|
| **D-01** | **Firmar G3 de F1** (T-172) y **ratificar ADR-009 y ADR-011** | Cierre formal de F1; pasa T-172 a `[x]`; ADR-009/011 dejan de estar «sujetos a ratificación» | Autor del proyecto | Revisar `docs/status/E-07-report.md`; registrar la firma en la tabla «Puertas de aprobación» de `docs/00-constitucion.md` §11 y el acta en `docs/01-spec.md` §12, y actualizar este registro. No requiere cambios de código | **Abierta** |
| **D-02** | **Proveedor y servidor de *staging***: nube/VPS, región, tamaño y presupuesto, dominio y DNS, correo para Let's Encrypt, acceso SSH | T-170 (despliegue real, TLS, `ext-ev`, Supervisor, *timers*) y las mediciones de T-008/T-171/T-206/T-207 en *staging* | Autor / negocio | VPS Linux Ubuntu LTS (2 vCPU / 4 GB) con Docker Engine + Compose v2; subdominio dedicado de *staging*; `LETSENCRYPT_STAGING=1` en el primer ensayo y `0` al cerrar | **Abierta** |
| **D-03** | **Copia externa y monitoreo**: destino `rclone` (S3/Backblaze/Drive/otro), credenciales, calendario de restauración, *binlog*/PITR, servicio de monitoreo y destinatario de alertas | RNF-05, RNF-12, RNF-17; cierre operativo de T-170 | Autor / negocio | Configurar `BACKUP_OFFSITE_TARGET` desde el día 1; sonda HTTPS `/api/v1/health` cada 1–5 min con alerta por correo/chat | **Abierta** |
| **D-04** | **Cuenta Twilio y costos SMS** (ADR-006): `TWILIO_ACCOUNT_SID`, `TWILIO_AUTH_TOKEN`, `TWILIO_FROM`, registro de *sender* en Colombia, presupuesto por SMS/mes y límite de gasto | Envío real de OTP en *staging*/producción; T-137/T-138 dejan de depender de `LogOtpChannel`; costos que ADR-006 exige validar antes de producción | Autor / negocio | Cuenta Twilio con número de prueba en *staging*; registrar *sender* antes de producción; fijar alerta de presupuesto. `deploy-staging.sh` exige `BOOKING_OTP_CHANNEL=sms`, `BOOKING_OTP_DEBUG=false` y credenciales Twilio reales | **Abierta** |
| **D-05** | **WebPageTest real o dispensa** (T-164): crear cuenta/correr dispositivo real o aceptar formalmente Lighthouse CI como evidencia equivalente | Cierre de T-164 y RNF-06 | Autor | Ejecutar una corrida WebPageTest móvil real cuando haya cuenta; si no, registrar dispensa con control de cambios (CC) y cerrar T-164 como «satisfecho por Lighthouse CI» | **Abierta** |
| **D-06** | **Publicación en GitHub y protección de rama**: *push* de los *commits* locales, PR, primer *run* remoto de `booking-web`/`infra`/E-08, `apply-branch-protection.ps1` con el 4.º check | Validación remota real del CI y protección completa de `main` | Autor (requiere `gh auth login` con permisos de admin) | El PR #4 se fusionó con *squash* en `main` (`46d6953`) el 2026-12-27 tras 4 jobs en verde y con la protección de `main` reaplicada con 4 checks. Dejar aprobaciones en 0 mientras haya un solo *maintainer* | **Cerrada (2026-12-27)** |
| **D-07** | **Distribución interna de la app del barbero** (T-229): `applicationId` Android, *bundle id* iOS, nombre visible, *keystore*/firma, cuenta Google Play Console, cuenta Apple Developer Program y lista de *testers* | T-229 y el criterio de salida F2 («app en distribución interna»); no bloquea el código de E-10 | Autor / negocio | Definir identificadores `com.bloxysoft.fadespace...` antes de T-220; adquirir cuentas de desarrollador con antelación (la revisión de Apple tarda) | **Abierta** |
| **D-08** | **Pasarela de pagos (ADR-008)**: elegir Wompi, Stripe u otra, y escribir el ADR antes de T-331 | RF-36, suscripciones F3 (OQ-04) | Autor / negocio | Decidir antes de arrancar E-16; no bloquea F2 | **Abierta** |
| **D-09** | **Validar matriz de planes y precios con negocio** (OQ-01): precios, límites de tramos `pro_barbershop` y límites del plan `enterprise` (hoy «Reservado» en §9) | T-330, `PlanGate`, *feature gating* y `ESC-20` en F3 | Autor / negocio | Cerrar la matriz antes de E-16; si cambia algo, hacerlo por control de cambios | **Abierta** |
| **D-10** | **Privacidad y Ley 1581**: texto de consentimiento y política de privacidad, retención/purga de `audit_logs` y datos de clientes, contacto del responsable y revisión legal | RNF-11, T-312, T-341 y operación con datos reales en producción | Autor / negocio / asesoría legal | Redactar política y texto de consentimiento antes de abrir producción; definir ventana de anonimización y purga de auditoría | **Abierta** |
| **D-11** | **WhatsApp Cloud API / Meta** (riesgo de `02-plan.md` §12): verificación de negocio, número, plantillas de confirmación/recordatorio/oferta y su aprobación | T-310, T-311 y RF-35 en F3 | Autor / negocio | Iniciar la verificación y el borrador de plantillas durante F2 (la aprobación de Meta tarda) | **Abierta** |

D-06 — Cerrada el 2026-12-27 por el autor del proyecto. Decisión: fusionar el PR #4 con *squash* en `main`
(`46d6953`) tras el CI remoto en verde con los 4 jobs (Backend, Reserva web, Mobile e Infra; run `52164699638`) y
con la protección de `main` reaplicada con 4 checks. Impacto: `main` actualizada, P-01/P-02/P-03 cerrados,
`docs/ci.md`, `README.md` y el resumen actualizados; no cambia código de aplicación.

### Formato para cerrar una decisión

Al cerrar una `D-NN`, sustituir «Abierta» por «Cerrada (fecha)» y añadir una línea debajo de la tabla:

```text
D-NN — Cerrada el AAAA-MM-DD por <nombre>. Decisión: <resumen>. Impacto: <archivos/ADR/CC actualizados>.
```

---

## 3. Pendientes técnicos y de documentación (no requieren decisión humana)

| ID | Pendiente | Estado actual | Dónde se cierra |
|---|---|---|---|
| **P-01** | *Push* de E-06, E-07, E-08 y de esta pasada de documentación | **Cumplido:** **PR #4** fusionado en `main` con *squash* (`46d6953`, 2026-12-27; run `52164699638` en verde) | Cerrado (D-06) |
| **P-02** | Primer *run* remoto del CI con `booking-web`, `infra` y las pruebas de E-08 | **Cumplido:** 4 jobs en verde en el PR #4 (2026-12-27) | Cerrado (D-06) |
| **P-03** | Protección de `main` con el 4.º check (`Reserva web (Vite, Playwright E2E, Lighthouse CI)`) | **Cumplido:** protección reaplicada con 4 checks el 2026-12-27 | Cerrado (D-06) |
| **P-04** | Despliegue real en *staging*: `docker build`/`compose up`, `ext-ev`, Supervisor con `supervisord` real, TLS Let's Encrypt, *timers* systemd, respaldo programado, `rclone`/PITR, monitoreo | Artefactos validados en local con `compose config`, `bash -n`, `nginx -t` y simulacro de respaldo | T-170 con D-02/D-03/D-04 |
| **P-05** | Verificación WebPageTest con dispositivo real (T-164) | Lighthouse CI local y en job; sin dispositivo real | D-05 |
| **P-06** | Validación en dispositivo real y medición en *staging* de T-008/T-206/T-207/T-171 | Medido en *loopback* Windows; diferencia documentada (Redis 5 local, 5 nodos Reverb) | D-02 + T-008/T-170 |
| **P-07** | Ejecutar `k6 run backend/tests/Load/ws-latency.js` | Solo `node --check`; la corrida real usó `ws-latency.mjs` (Node) | Entorno con k6 o *staging* (T-207/T-344) |
| **P-08** | Prueba E2E con Redis realmente caído en *staging* | Fallo de *broadcast* simulado en local (`RedisDownTest`) y sondeo cada 15 s en Flutter | T-344 |
| **P-09** | Consumo de *snapshots*, reconexión y *fallback* de sondeo dentro de la app del barbero | Paquete `fadespace_realtime` y endpoints listos | T-222/T-228 (E-10) |
| **P-10** | Gestión/auditoría de *display devices* y Pantalla de TV (UI) | Migración `display_devices`, modelo, `realtime:display-token` y autorización ya implementados en E-08 (T-204) | T-243/T-244/T-245 (E-11) |
| **P-11** | Cobertura formal ≥ 80 % PHP (`Domain`/`Application`) y ≥ 70 % Flutter (`domain`/`data`), y `EXPLAIN` formal de consultas | Pruebas funcionales en verde; no hay reporte de cobertura ni `EXPLAIN` archivado | RNF-13/RNF-14, T-171/T-345 |
| **P-12** | Contrato OpenAPI final de `/api/v1` y *runbooks* de cierre | No existe `docs/openapi/` aún (el plan lo prevé) | T-345 |
| **P-13** | Checklist manual de accesibilidad/WCAG 2.1 AA y 360 px en dispositivo real | Lighthouse accesibilidad 100 y pruebas de semántica; falta revisión manual | T-343 |
| **P-14** | Retención/purga de `audit_logs` y anonimización de clientes | Registro completo sin política de retención | T-341 / D-10 |
| **P-15** | Validación de envío real de OTP con Twilio y medición de entrega/fallo | `SmsOtpChannel` implementado; solo `LogOtpChannel` probado en local/E2E | D-04 + T-137/T-138 |

---

## 4. Aclaraciones cerradas en esta pasada (2026-12-27)

Estas inconsistencias ya no quedan abiertas en la documentación:

1. **Contrato de tiempo real en la especificación:** se añadió `01-spec.md` §8.13 y el registro **CC-09** con
   canales, sobre `{version, emitted_at, tenant_id, data}`, eventos, *snapshots*, *display tokens*, sondeo y
   degradación segura de E-08.
2. **README actualizado** con el estado real (E-06/E-07/E-08), rutas `/reservar`, `/mi-cita` y `/dashboard`,
   comandos de tiempo real y enlace a este registro.
3. **Variables de entorno de OTP/Twilio:** se añadieron `BOOKING_OTP_*` y `TWILIO_*` a `backend/.env.example` y a
   `infra/env/staging.env.example`; `scripts/deploy-staging.sh` ahora exige credenciales Twilio reales y rechaza
   `BOOKING_OTP_CHANNEL=log` y `BOOKING_OTP_DEBUG=true` en *staging* (evita desplegar con OTP solo en logs o
   expuesto en la UI); el runbook y `docs/ci.md` reflejan el cambio.
4. **Trazabilidad:** se corrigieron filas obsoletas —RNF-03 y RF-11 ya reflejan la validación 50-way sobre
   MySQL 8.4/Redis de E-07, RF-25 y T-243 aclaran que la base de `display_devices` ya existe desde E-08— y se
   añadió el enlace a este registro.
5. **ADR:** `adr/README.md` refleja que ADR-009 y ADR-011 esperan ratificación humana en G3; ADR-001 y ADR-006
   llevan nota de vigencia corrigiendo afirmaciones ya superadas (G2 firmada y OQ-03 resuelta) y referencias a
   pruebas/tareas inexistentes.
6. **Plan:** `02-plan.md` §10 incluye ADR-010/011 y §7 aclara que el *snapshot* de TV es
   `GET /api/v1/realtime/snapshots/queue` con *display token*.
7. **Seguridad:** `nesbot/carbon` 3.17.0 y `symfony/translation` 8.2.2 aplicados el 2026-12-27; auditoría limpia.
8. **READMEs y CHANGELOGs móviles:** reemplazados `fadespace_ui`, `fadespace_core`, `fadespace_api`,
   `fadespace_realtime` y `barber_app`, que aún tenían plantillas `TODO` o de proyecto recién creado.
9. **CI remoto y protección:** el PR #4 ejecutó los 4 jobs en verde (incluido Lighthouse CI con
   `--no-sandbox --disable-dev-shm-usage` en Actions), `main` quedó protegida con los 4 checks obligatorios y el PR
   se fusionó con *squash* el 2026-12-27 (`46d6953`; run final `52164699638` con 4 jobs verdes).

---

## 5. Criterio para decir «listo para el siguiente sprint»

Antes de abrir el siguiente sprint (E-09/E-10) debe estar cumplido lo marcado como **obligatorio**; lo demás
puede avanzar en paralelo sin bloquear código:

| Requisito | Tipo | Estado |
|---|---|---|
| `composer quality` en verde y auditoría limpia | Obligatorio | **Cumplido** (Pint, PHPStan 8, audit, Pest 243/1487) |
| `flutter analyze` + pruebas del workspace | Obligatorio | **Cumplido** en todo el workspace móvil: `dart format` sin cambios, `flutter analyze` sin avisos y 35 pruebas en 5 paquetes/apps |
| Documentación de contrato y estado al día (spec, README, tareas, trazabilidad, ADR) | Obligatorio | **Cumplido** en esta pasada |
| Cambios de E-06…E-08 publicados y CI remoto en verde | Obligatorio | **Cumplido** — PR #4 fusionado en `main` (`46d6953`) con 4 jobs en verde (D-06 y P-01 cerrados) |
| Protección de `main` con los 4 checks | Recomendado antes de E-09 | **Cumplido** — protección reaplicada el 2026-12-27 (P-03) |
| G3 de F1 firmada (T-172) y ADR-009/011 ratificados | Obligatorio para declarar F1 cerrada | Pendiente — D-01 |
| *Staging* público operativo (T-170) con TLS, respaldo y monitoreo | Obligatorio para cerrar F1 y para defender T-008/T-164/T-171 en *staging* | Pendiente — D-02/D-03/D-04 |
| Twilio real y envío de OTP verificado | Obligatorio antes de producción | Pendiente — D-04 |
| Cuentas de distribución móvil y privacidad legal | Obligatorio antes de T-229/producción (F2/F3) | Pendiente — D-07/D-10 |

**Orden sugerido:** (1) D-01: firma G3 y ratificación de ADR; (2) en paralelo, iniciar E-09/E-10 en local;
(3) D-02/D-03/D-04 para montar *staging* y cerrar T-170/T-164/T-008; (4) D-07/D-10/D-11 antes del cierre de F2;
(5) D-08/D-09 antes de F3.

---

## 6. Referencias

- Cierre y límites por épica: `docs/status/E-06-report.md`, `E-07-report.md`, `E-08-report.md`.
- Tareas y estados: `docs/03-tasks.md`; matriz: `docs/04-traceability.md`.
- Decisiones de arquitectura: `docs/adr/README.md`.
- Operación: `docs/runbooks/deployment-staging.md`, `backup-restore.md`, `realtime-monitoring.md`.
- Pipeline y ramas: `docs/ci.md`.
