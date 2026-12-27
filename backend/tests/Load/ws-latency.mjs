#!/usr/bin/env node
// Prueba de carga WebSocket de FadeSpace (T-207, RNF-01, RNF-02).
//
// Abre N conexiones concurrentes al protocolo Pusher de Laravel Reverb, se
// suscribe al canal público `fadespace.probe`, publica M eventos sintéticos
// por la API HTTP de Reverb (firmada como Pusher) y mide la latencia
// `recibido_en_cliente - emitted_at` (reloj local del cliente).
//
// Requiere Node.js >= 22 (WebSocket y fetch nativos). Alternativa sin k6 al
// script `ws-latency.js`. Uso:
//
//   node tests/Load/ws-latency.mjs --connections=1000 --events=10 \
//     --ws-urls=ws://127.0.0.1:8080,ws://127.0.0.1:8081 \
//     --http-url=http://127.0.0.1:8080 \
//     --output=../docs/status/evidence/E-08/ws-latency.json
//
// Variables de entorno equivalentes en MAYÚSCULAS: CONNECTIONS, EVENTS,
// WS_URLS, HTTP_URL, APP_ID, APP_KEY, APP_SECRET, INTERVAL_MS, OUTPUT...
// Código de salida 0 si cumple todos los umbrales; 2 si no cumple; 1 si hay un
// error de ejecución.

import { createHash, createHmac } from 'node:crypto';
import { writeFile, mkdir } from 'node:fs/promises';
import { dirname } from 'node:path';

const CHANNEL = 'fadespace.probe';
const EVENT = 'realtime.probe';

function option(name, fallback) {
  const prefix = `--${name}=`;
  const raw = process.argv.slice(2).find((arg) => arg.startsWith(prefix));
  if (raw !== undefined) {
    return raw.slice(prefix.length);
  }
  const envName = name.replaceAll('-', '_').toUpperCase();
  return process.env[envName] ?? fallback;
}

function numericOption(name, fallback) {
  const value = Number(option(name, String(fallback)));
  return Number.isFinite(value) ? value : fallback;
}

function normalizeWsUrl(url) {
  return url
    .trim()
    .replace(/\/$/, '')
    .replace(/^http:\/\//, 'ws://')
    .replace(/^https:\/\//, 'wss://');
}

const wsUrls = option('ws-urls', 'ws://127.0.0.1:8080')
  .split(',')
  .map(normalizeWsUrl)
  .filter((url) => url !== '');
const httpUrl = option('http-url', 'http://127.0.0.1:8080').replace(/\/$/, '');
const appId = option('app-id', '100001');
const appKey = option('app-key', 'fadespace-local-key');
const appSecret = option('app-secret', 'fadespace-local-secret');
const connections = Math.max(1, Math.trunc(numericOption('connections', 1000)));
const events = Math.max(1, Math.trunc(numericOption('events', 10)));
const intervalMs = Math.max(0, numericOption('interval-ms', 250));
const connectTimeoutMs = Math.max(1000, numericOption('connect-timeout-ms', 20000));
const drainMs = Math.max(0, numericOption('drain-ms', 1500));
const thresholdMs = numericOption('threshold-ms', 200);
const minDeliveryRate = numericOption('min-delivery-rate', 0.99);
const output = option('output', '');
const probeId = `load-${Date.now().toString(36)}-${process.pid}`;

const state = {
  ready: 0,
  failed: 0,
  failures: {},
  samples: [],
  perSequence: new Map(),
  transportErrors: 0,
  unexpectedMessages: 0,
  sockets: [],
};

function recordFailure(reason) {
  state.failures[reason] = (state.failures[reason] ?? 0) + 1;
}

function decodeData(raw) {
  if (typeof raw === 'string') {
    try {
      return JSON.parse(raw);
    } catch {
      return {};
    }
  }
  if (raw && typeof raw === 'object') {
    return raw;
  }
  return {};
}

function openClient(index) {
  return new Promise((resolve) => {
    const base = wsUrls[index % wsUrls.length];
    const url = `${base}/app/${encodeURIComponent(appKey)}?protocol=7&client=fadespace-load&version=0.1.0`;
    let settled = false;

    const ws = new WebSocket(url);
    state.sockets.push(ws);

    const timeout = setTimeout(() => {
      if (!settled) {
        settled = true;
        state.failed++;
        recordFailure('timeout');
        resolve();
      }
      try {
        ws.close();
      } catch {
        // El socket ya estaba cerrado.
      }
    }, connectTimeoutMs);

    const fail = (reason) => {
      if (settled) {
        return;
      }
      settled = true;
      clearTimeout(timeout);
      state.failed++;
      recordFailure(reason);
      resolve();
    };

    ws.addEventListener('message', (message) => {
      let decoded;
      try {
        decoded = JSON.parse(typeof message.data === 'string' ? message.data : String(message.data));
      } catch {
        state.unexpectedMessages++;
        return;
      }

      const eventName = decoded.event;

      if (eventName === 'pusher:connection_established') {
        ws.send(
          JSON.stringify({
            event: 'pusher:subscribe',
            data: { channel: CHANNEL },
          }),
        );
        return;
      }

      if (eventName === 'pusher_internal:subscription_succeeded') {
        if (!settled) {
          settled = true;
          clearTimeout(timeout);
          state.ready++;
          resolve();
        }
        return;
      }

      if (eventName === 'pusher:ping') {
        ws.send(JSON.stringify({ event: 'pusher:pong', data: {} }));
        return;
      }

      if (eventName === 'pusher:error') {
        state.transportErrors++;
        fail('pusher_error');
        return;
      }

      if (eventName !== EVENT) {
        return;
      }

      const payload = decodeData(decoded.data);
      const sequence = payload.sequence;
      const emittedAt = payload.emitted_at;

      if (typeof emittedAt !== 'string') {
        return;
      }

      const emittedMs = Date.parse(emittedAt);
      if (!Number.isFinite(emittedMs)) {
        return;
      }

      state.samples.push(Date.now() - emittedMs);
      state.perSequence.set(sequence, (state.perSequence.get(sequence) ?? 0) + 1);
    });

    ws.addEventListener('error', () => {
      state.transportErrors++;
      fail('error');
    });

    ws.addEventListener('close', (event) => {
      if (!settled) {
        fail(`closed_${event.code}`);
      }
    });
  });
}

function signEventBody(body) {
  const bodyMd5 = createHash('md5').update(body).digest('hex');
  const authTimestamp = String(Math.floor(Date.now() / 1000));
  const params = {
    auth_key: appKey,
    auth_timestamp: authTimestamp,
    auth_version: '1.0',
    body_md5: bodyMd5,
  };
  const query = Object.keys(params)
    .sort()
    .map((key) => `${key}=${params[key]}`)
    .join('&');
  const path = `/apps/${appId}/events`;
  const signature = createHmac('sha256', appSecret)
    .update(`POST\n${path}\n${query}`)
    .digest('hex');

  return `${httpUrl}${path}?${query}&auth_signature=${signature}`;
}

async function emitEvent(sequence) {
  const emittedAt = new Date().toISOString();
  const body = JSON.stringify({
    name: EVENT,
    channel: CHANNEL,
    data: JSON.stringify({
      probe_id: probeId,
      sequence,
      emitted_at: emittedAt,
    }),
  });
  const response = await fetch(signEventBody(body), {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body,
    signal: AbortSignal.timeout(10_000),
  });

  if (!response.ok) {
    throw new Error(`Reverb respondió ${response.status}: ${await response.text()}`);
  }
}

function round(value) {
  return Math.round(value * 1000) / 1000;
}

function percentile(sorted, p) {
  if (sorted.length === 0) {
    return null;
  }
  const index = Math.min(
    sorted.length - 1,
    Math.max(0, Math.round((sorted.length - 1) * p)),
  );

  return round(sorted[index]);
}

function sleep(ms) {
  return new Promise((resolve) => setTimeout(resolve, ms));
}

async function closeAll() {
  const pending = state.sockets
    .filter((ws) => ws.readyState === WebSocket.OPEN || ws.readyState === WebSocket.CONNECTING)
    .map(
      (ws) =>
        new Promise((resolve) => {
          const done = () => resolve();
          ws.addEventListener('close', done, { once: true });
          setTimeout(done, 1000);
          try {
            ws.close(1000, 'load-test-finished');
          } catch {
            done();
          }
        }),
    );

  await Promise.all(pending);
}

async function main() {
  const startedAt = Date.now();
  console.log(
    `[ws-latency] ${connections} conexiones → ${wsUrls.join(', ')} | ${events} eventos cada ${intervalMs} ms`,
  );

  const openPromises = [];
  for (let index = 0; index < connections; index++) {
    openPromises.push(openClient(index));
  }
  await Promise.all(openPromises);

  const connectMs = Date.now() - startedAt;
  console.log(`[ws-latency] listas ${state.ready}/${connections} conexiones en ${connectMs} ms`);

  const emitStartedAt = Date.now();
  let emitError = null;
  try {
    for (let sequence = 1; sequence <= events; sequence++) {
      try {
        await emitEvent(sequence);
      } catch (error) {
        emitError = error;
        break;
      }
      if (sequence < events && intervalMs > 0) {
        await sleep(intervalMs);
      }
    }

    await sleep(drainMs);
  } finally {
    await closeAll();
  }

  if (emitError !== null) {
    throw emitError;
  }

  const sorted = [...state.samples].sort((a, b) => a - b);
  const expectedPerReadyClient = events;
  const expectedDeliveries = state.ready * expectedPerReadyClient;
  const deliveryRate =
    expectedDeliveries === 0 ? 0 : state.samples.length / expectedDeliveries;
  const p95 = percentile(sorted, 0.95);
  const missingBySequence = {};
  for (let sequence = 1; sequence <= events; sequence++) {
    missingBySequence[sequence] = state.ready - (state.perSequence.get(sequence) ?? 0);
  }
  const withinLatency = p95 !== null && p95 < thresholdMs;
  const withinDelivery = deliveryRate >= minDeliveryRate;
  const enoughConnections = state.ready >= connections;
  const passed = withinLatency && withinDelivery && enoughConnections;

  const summary = {
    scenario: 'ws-load',
    transport: 'reverb-pusher-protocol',
    auth: 'pusher-http-api-hmac-sha256',
    probe_id: probeId,
    target_connections: connections,
    connections_ready: state.ready,
    connection_failures: state.failed,
    connection_failure_reasons: state.failures,
    transport_errors: state.transportErrors,
    ws_urls: wsUrls,
    http_url: httpUrl,
    redis_scaling_nodes: wsUrls.length,
    events_emitted: events,
    expected_deliveries: expectedDeliveries,
    samples_received: state.samples.length,
    delivery_rate: round(deliveryRate),
    missing_by_sequence: missingBySequence,
    measurement: 'client_received_epoch_ms - emitted_at_utc_ms',
    connect_ms: connectMs,
    emit_window_ms: Date.now() - emitStartedAt - drainMs,
    total_ms: Date.now() - startedAt,
    threshold_ms: thresholdMs,
    min_delivery_rate: minDeliveryRate,
    p50_ms: percentile(sorted, 0.5),
    p95_ms: p95,
    p99_ms: percentile(sorted, 0.99),
    min_ms: sorted.length > 0 ? round(sorted[0]) : null,
    max_ms: sorted.length > 0 ? round(sorted[sorted.length - 1]) : null,
    within_latency_budget: withinLatency,
    within_delivery_budget: withinDelivery,
    all_connections_ready: enoughConnections,
    result: passed ? 'OK' : 'FAILED',
  };

  const encoded = `${JSON.stringify(summary, null, 2)}\n`;
  console.log(encoded);

  if (output !== '') {
    await mkdir(dirname(output), { recursive: true });
    await writeFile(output, encoded, 'utf8');
  }

  process.exitCode = passed ? 0 : 2;
}

main().catch((error) => {
  console.error(`[ws-latency] ERROR: ${error instanceof Error ? error.message : String(error)}`);
  process.exitCode = 1;
});
