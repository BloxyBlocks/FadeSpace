// Prueba de carga WebSocket de FadeSpace (T-207, RNF-01, RNF-02).
//
// 1.000 conexiones concurrentes al protocolo Pusher de Laravel Reverb,
// suscritas a `fadespace.probe`; un emisor publica eventos sintéticos por la
// API HTTP de Reverb con firma HMAC-SHA256 y cada cliente mide
// `recibido_en_cliente - emitted_at` (Date.now() del cliente contra el reloj
// UTC del emisor; ejecutar emisor y clientes en la misma máquina o con relojes
// sincronizados por NTP).
//
// Ejecutar desde backend/tests/Load:
//   k6 run ws-latency.js
//   CONNECTIONS=1000 EVENTS=10 EMITTER_START_SECONDS=15 \
//     WS_URLS=ws://127.0.0.1:8080,ws://127.0.0.1:8081 \
//     K6_SUMMARY_PATH=../../../docs/status/evidence/E-08/ws-latency-k6.json \
//     k6 run ws-latency.js
//
// Variables:
//   WS_URLS / WS_URL        URLs de uno o varios nodos Reverb separados por coma
//                           (ws://127.0.0.1:8080 por defecto)
//   HTTP_URL                URL HTTP de Reverb para publicar (http://127.0.0.1:8080)
//   APP_ID / APP_KEY / APP_SECRET  credenciales de la app Reverb
//   CONNECTIONS             (1000) conexiones concurrentes
//   EVENTS                  (10) eventos emitidos
//   INTERVAL_MS             (250) intervalo entre eventos
//   EMITTER_START_SECONDS   (15) espera antes de emitir (rampa de conexiones)
//   DRAIN_MS                (1500) margen de recepción antes de cerrar
//   THRESHOLD_MS            (200) presupuesto p95 de RNF-01
//   MIN_READY_CONNECTIONS   (CONNECTIONS) conexiones suscritas mínimas
//   K6_SUMMARY_PATH         (opcional) ruta del resumen JSON de evidencia
import crypto from 'k6/crypto';
import http from 'k6/http';
import ws from 'k6/ws';
import { check, sleep } from 'k6';
import { Counter, Trend } from 'k6/metrics';

const CHANNEL = 'fadespace.probe';
const EVENT = 'realtime.probe';
const normalizeWsUrl = (url) =>
  url
    .trim()
    .replace(/\/$/, '')
    .replace(/^http:\/\//, 'ws://')
    .replace(/^https:\/\//, 'wss://');
const WS_URLS = (__ENV.WS_URLS || __ENV.WS_URL || 'ws://127.0.0.1:8080')
  .split(',')
  .map(normalizeWsUrl)
  .filter((url) => url !== '');
const HTTP_URL = (__ENV.HTTP_URL || 'http://127.0.0.1:8080').replace(/\/$/, '');
const APP_ID = __ENV.APP_ID || '100001';
const APP_KEY = __ENV.APP_KEY || 'fadespace-local-key';
const APP_SECRET = __ENV.APP_SECRET || 'fadespace-local-secret';
const CONNECTIONS = Number(__ENV.CONNECTIONS || 1000);
const EVENTS = Number(__ENV.EVENTS || 10);
const INTERVAL_MS = Number(__ENV.INTERVAL_MS || 250);
const EMITTER_START_SECONDS = Number(__ENV.EMITTER_START_SECONDS || 15);
const DRAIN_MS = Number(__ENV.DRAIN_MS || 1500);
const THRESHOLD_MS = Number(__ENV.THRESHOLD_MS || 200);
const MIN_READY = Number(__ENV.MIN_READY_CONNECTIONS || CONNECTIONS);
const PROBE_ID = `k6-${Date.now().toString(36)}`;
const EMIT_WINDOW_SECONDS = Math.ceil((EVENTS * INTERVAL_MS + DRAIN_MS) / 1000);
const HOLD_SECONDS = Math.max(
  20,
  EMITTER_START_SECONDS + EMIT_WINDOW_SECONDS + 8,
);

const connectionsReady = new Counter('ws_connections_ready');
const connectionsFailed = new Counter('ws_connections_failed');
const eventsReceived = new Counter('ws_events_received');
const latency = new Trend('ws_latency_ms', true);

export const options = {
  scenarios: {
    connections: {
      executor: 'per-vu-iterations',
      exec: 'connectClient',
      vus: CONNECTIONS,
      iterations: 1,
      maxDuration: `${HOLD_SECONDS + 10}s`,
      gracefulStop: '5s',
    },
    emitter: {
      executor: 'shared-iterations',
      exec: 'emitEvents',
      vus: 1,
      iterations: 1,
      startTime: `${EMITTER_START_SECONDS}s`,
      maxDuration: `${EMIT_WINDOW_SECONDS + 15}s`,
      gracefulStop: '5s',
    },
  },
  thresholds: {
    ws_latency_ms: [`p(95)<${THRESHOLD_MS}`],
    ws_connections_ready: [`count>=${MIN_READY}`],
    checks: ['rate>0.99'],
  },
  summaryTrendStats: ['min', 'avg', 'med', 'max', 'p(90)', 'p(95)', 'p(99)'],
};

export function connectClient() {
  const baseUrl = WS_URLS[(__VU - 1) % WS_URLS.length];
  const url =
    `${baseUrl}/app/${encodeURIComponent(APP_KEY)}` +
    '?protocol=7&client=fadespace-load&version=0.1.0';
  const state = { ready: false };

  const response = ws.connect(url, {}, (socket) => {
    socket.on('message', (message) => {
      let decoded;
      try {
        decoded = JSON.parse(message);
      } catch (_error) {
        return;
      }

      if (decoded.event === 'pusher:connection_established') {
        socket.send(
          JSON.stringify({
            event: 'pusher:subscribe',
            data: { channel: CHANNEL },
          }),
        );
        return;
      }

      if (decoded.event === 'pusher_internal:subscription_succeeded') {
        if (!state.ready) {
          state.ready = true;
          connectionsReady.add(1);
        }
        return;
      }

      if (decoded.event === 'pusher:ping') {
        socket.send(JSON.stringify({ event: 'pusher:pong', data: {} }));
        return;
      }

      if (decoded.event !== EVENT) {
        return;
      }

      let payload = decoded.data;
      if (typeof payload === 'string') {
        try {
          payload = JSON.parse(payload);
        } catch (_error) {
          return;
        }
      }

      const emittedMs = Date.parse(payload?.emitted_at);
      if (!Number.isFinite(emittedMs)) {
        return;
      }

      eventsReceived.add(1);
      latency.add(Date.now() - emittedMs);
    });

    socket.on('error', () => {
      if (!state.ready) {
        connectionsFailed.add(1);
      }
    });

    socket.setTimeout(() => {
      socket.close();
    }, HOLD_SECONDS * 1000);
  });

  check(response, {
    'handshake WebSocket 101': (r) => r !== null && r !== undefined && r.status === 101,
  });
  check(state, {
    'suscripción confirmada por Reverb': (s) => s.ready === true,
  });
  if (!state.ready) {
    connectionsFailed.add(1);
  }
  sleep(0.1);
}

export function emitEvents() {
  for (let sequence = 1; sequence <= EVENTS; sequence++) {
    const emittedAt = new Date().toISOString();
    const body = JSON.stringify({
      name: EVENT,
      channel: CHANNEL,
      data: JSON.stringify({
        probe_id: PROBE_ID,
        sequence,
        emitted_at: emittedAt,
      }),
    });
    const bodyMd5 = crypto.md5(body, 'hex');
    const timestamp = String(Math.floor(Date.now() / 1000));
    const query =
      `auth_key=${APP_KEY}&auth_timestamp=${timestamp}` +
      `&auth_version=1.0&body_md5=${bodyMd5}`;
    const signature = crypto.hmac(
      'sha256',
      APP_SECRET,
      `POST\n/apps/${APP_ID}/events\n${query}`,
      'hex',
    );
    const response = http.post(
      `${HTTP_URL}/apps/${APP_ID}/events?${query}&auth_signature=${signature}`,
      body,
      { headers: { 'Content-Type': 'application/json' } },
    );

    check(response, {
      'evento aceptado por Reverb (200)': (r) => r.status === 200,
    });

    if (sequence < EVENTS && INTERVAL_MS > 0) {
      sleep(INTERVAL_MS / 1000);
    }
  }

  sleep(DRAIN_MS / 1000);
}

export function handleSummary(data) {
  const metrics = data.metrics;
  const latencyMetric = metrics.ws_latency_ms ?? {};
  const latencyValues = latencyMetric.values ?? {};
  const latencyThresholds = latencyMetric.thresholds ?? {};
  const readyCount = metrics.ws_connections_ready?.values?.count ?? 0;
  const failedCount = metrics.ws_connections_failed?.values?.count ?? 0;
  const receivedCount = metrics.ws_events_received?.values?.count ?? 0;
  const checksRate = metrics.checks?.values?.rate ?? null;
  const latencyKey = `p(95)<${THRESHOLD_MS}`;
  const readyKey = `count>=${MIN_READY}`;

  const compact = {
    scenario: 'ws-load',
    metric: 'ws_latency_ms',
    transport: 'reverb-pusher-protocol',
    auth: 'pusher-http-api-hmac-sha256',
    probe_id: PROBE_ID,
    target_connections: CONNECTIONS,
    connections_ready: readyCount,
    connections_failed: failedCount,
    events_emitted: EVENTS,
    samples_received: receivedCount,
    delivery_rate:
      readyCount > 0 && EVENTS > 0 ? receivedCount / (readyCount * EVENTS) : 0,
    ws_urls: WS_URLS,
    http_url: HTTP_URL,
    redis_scaling_nodes: WS_URLS.length,
    emitter_start_seconds: EMITTER_START_SECONDS,
    interval_ms: INTERVAL_MS,
    measurement: 'client_received_epoch_ms - emitted_at_utc_ms',
    checks_rate: checksRate,
    ws_latency_ms: {
      min: latencyValues.min ?? null,
      avg: latencyValues.avg ?? null,
      med: latencyValues.med ?? null,
      p90: latencyValues['p(90)'] ?? null,
      p95: latencyValues['p(95)'] ?? null,
      p99: latencyValues['p(99)'] ?? null,
      max: latencyValues.max ?? null,
      threshold_ms: THRESHOLD_MS,
    },
    thresholds: {
      [`ws_latency_ms ${latencyKey}`]: latencyThresholds[latencyKey]?.ok ?? null,
      [`ws_connections_ready ${readyKey}`]:
        metrics.ws_connections_ready?.thresholds?.[readyKey]?.ok ?? null,
      'checks rate>0.99': metrics.checks?.thresholds?.['rate>0.99']?.ok ?? null,
    },
  };

  const output = {
    stdout: `${JSON.stringify(compact, null, 2)}\n`,
  };

  if (__ENV.K6_SUMMARY_PATH) {
    output[__ENV.K6_SUMMARY_PATH] = `${JSON.stringify(compact, null, 2)}\n`;
  }

  return output;
}
