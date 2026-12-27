# `fadespace_realtime`

Cliente WebSocket en Dart/Flutter para **Laravel Reverb** (protocolo Pusher),
con reconexión, autorización de canales privados, monitor sintético de latencia
y sondeo REST de respaldo (RNF-01, RNF-15, RF-27, RF-28, ADR-004).

## Contenido

| Archivo | Responsabilidad |
|---|---|
| `lib/src/realtime_client.dart` | `ReverbClient`: conexión, máquina de estados (`disconnected`, `connecting`, `connected`, `reconnecting`), reconexión con *backoff* exponencial, re-suscripción y `pusher:ping`/`pong` |
| `lib/src/realtime_config.dart` | `RealtimeConfig` (`wsUrl`, `appKey`, delays de reconexión) |
| `lib/src/realtime_event.dart` | `RealtimeEvent` y `emittedAt` (sobre versionado, UTC) |
| `lib/src/realtime_transport.dart` | `RealtimeTransport` (abstracción para pruebas sin red) |
| `lib/src/realtime_latency_monitor.dart` | `RealtimeLatencyMonitor`: latencia `received_at - emitted_at`, p50/p95/min/max y umbral RNF-01 |
| `lib/src/realtime_polling_fallback.dart` | `RealtimePollingFallback`: sondeo cada 15 s mientras el WebSocket no esté conectado (RNF-15 / ESC-25) |
| `tool/latency_probe.dart` | Sonda CLI del monitor sintético (T-206) |

## Uso

```dart
final client = ReverbClient(config: RealtimeConfig(wsUrl: wsUrl, appKey: appKey));
final latency = RealtimeLatencyMonitor(thresholdMs: 200);
latencyBinding = client.events.listen(latency.observe);

final polling = RealtimePollingFallback(
  client: client,
  onPoll: () async => agendaController.refreshSnapshot(), // GET snapshot
)..start();

await client.connect();
await client.subscribe('private-tenant.$tenantId.barber.$barberId');
```

- Los canales privados se autorizan con `channelAuthorizer` (llamada a
  `/broadcasting/auth` con el token del usuario/dispositivo).
- Tras reconectar, el cliente re-suscribe los canales y la app solicita el
  *snapshot* REST correspondiente (T-205).
- Si el WebSocket cae o no puede conectar, `RealtimePollingFallback` sondea de
  inmediato y cada 15 s; al volver a `connected` detiene el temporizador.
- `RealtimeLatencyMonitor.observe` ignora eventos sin `emitted_at` válido y su
  resumen (`summary()`) informa `p95_ms` y `within_threshold` frente a 200 ms.

## Monitor sintético (T-206)

```bash
# Emitir 40 eventos de prueba (desde backend/)
php artisan realtime:probe --count=40 --interval=200

# Medir en el cliente (desde mobile/packages/fadespace_realtime/)
dart run tool/latency_probe.dart --url=ws://127.0.0.1:8080 \
  --key=fadespace-local-key --duration=15 --max-p95=200 \
  --output=../../../docs/status/evidence/E-08/latency-probe.json
```

Si el backend local publica hacia `REVERB_HOST=localhost`, Windows puede tardar ~200 ms por petición
debido a la resolución IPv6 de `localhost`; para la medición usar `REVERB_HOST=127.0.0.1` (en Docker/Compose
el host es el nombre del servicio `reverb`). El código de salida es `2` si el `p95` no cumple `--max-p95`.

## Pruebas

```bash
flutter pub get
dart format --output=none --set-exit-if-changed lib test tool
flutter analyze
flutter test
```
