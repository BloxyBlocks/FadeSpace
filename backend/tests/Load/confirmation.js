// Prueba de carga F1: confirmación de cita p95 < 600 ms (RNF-02, T-171).
//
// Ejecutar desde backend/tests/Load (donde vive load-fixture.json):
//   k6 run confirmation.js
//   BASE_URL=http://127.0.0.1:8000 CONFIRMATION_VUS=20 CONFIRMATION_ITERATIONS=400 \
//     K6_SUMMARY_PATH=../../../docs/status/evidence/E-07/load-confirmation-summary.json \
//     k6 run confirmation.js
//
// Cada iteración usa una pareja única (tenant, franja) gracias a
// exec.scenario.iterationInTest, por lo que no hay conflictos esperados entre
// confirmaciones concurrentes. El límite es tenants × 22 franjas del fixture.
// Requiere una base recién sembrada (seed-load-data.php --fresh).
//
// Variables:
//   BASE_URL                 (http://127.0.0.1:8000)
//   LOAD_FIXTURE             (./load-fixture.json)
//   CONFIRMATION_VUS         (20)
//   CONFIRMATION_ITERATIONS  (400)
//   K6_SUMMARY_PATH          (opcional) ruta del resumen JSON de evidencia
import http from 'k6/http';
import exec from 'k6/execution';
import { check } from 'k6';

const fixture = JSON.parse(open(__ENV.LOAD_FIXTURE || './load-fixture.json'));
const baseUrl = (__ENV.BASE_URL || 'http://127.0.0.1:8000').replace(/\/$/, '');
const vus = Number(__ENV.CONFIRMATION_VUS || 20);
const iterations = Number(__ENV.CONFIRMATION_ITERATIONS || 400);
const maxUnique = fixture.tenants.length * fixture.slots.length;

if (iterations > maxUnique) {
  throw new Error(
    `CONFIRMATION_ITERATIONS=${iterations} supera las ${maxUnique} parejas únicas (tenant, franja) del fixture.`,
  );
}

const runId = __ENV.K6_RUN_ID || `${Date.now()}`;

export const options = {
  scenarios: {
    confirmation: {
      executor: 'shared-iterations',
      vus,
      iterations,
      maxDuration: '180s',
      tags: { endpoint: 'confirmation' },
    },
  },
  thresholds: {
    http_req_failed: ['rate<0.01'],
    checks: ['rate>0.99'],
    'http_req_duration{endpoint:confirmation}': ['p(95)<600', 'p(99)<1200'],
  },
  summaryTrendStats: ['avg', 'min', 'med', 'max', 'p(90)', 'p(95)', 'p(99)'],
};

export default function () {
  const index = exec.scenario.iterationInTest;
  const tenantIndex = index % fixture.tenants.length;
  const slotIndex = Math.floor(index / fixture.tenants.length);
  const tenant = fixture.tenants[tenantIndex];
  const start = fixture.slots[slotIndex % fixture.slots.length];

  const payload = JSON.stringify({
    barber_id: tenant.barber_id,
    service_ids: [tenant.service_id],
    start,
  });

  const response = http.post(`${baseUrl}/api/v1/public/appointments`, payload, {
    headers: {
      Host: tenant.domain,
      Authorization: `Bearer ${tenant.customer_token}`,
      'Content-Type': 'application/json',
      Accept: 'application/json',
      'Idempotency-Key': `load-${index}-${runId}`,
    },
    tags: { endpoint: 'confirmation', tenant: tenant.domain },
  });

  let confirmed = false;
  try {
    const body = response.json();
    confirmed = body?.data?.status === 'confirmed' && typeof body?.data?.booking_reference === 'string';
  } catch (_error) {
    confirmed = false;
  }

  check(response, {
    'confirmación responde 201': (r) => r.status === 201,
    'confirmación devuelve cita confirmed': () => confirmed,
  });
}

export function handleSummary(data) {
  const metrics = data.metrics;
  const durationMetric = metrics['http_req_duration{endpoint:confirmation}'] ?? metrics.http_req_duration;
  const durationValues = durationMetric.values;
  const durationThresholds = durationMetric.thresholds ?? {};
  const failed = metrics.http_req_failed ? metrics.http_req_failed.values.rate : null;
  const checksRate = metrics.checks ? metrics.checks.values.rate : null;
  const iterationsDone = metrics.iterations ? metrics.iterations.values.count : 0;

  const compact = {
    metric: 'confirmation',
    base_url: baseUrl,
    fixture_date: fixture.date,
    tenants: fixture.tenants.length,
    vus,
    iterations: iterationsDone,
    http_req_failed_rate: failed,
    checks_rate: checksRate,
    http_req_duration: {
      min: durationValues.min,
      avg: durationValues.avg,
      med: durationValues.med,
      p90: durationValues['p(90)'],
      p95: durationValues['p(95)'],
      p99: durationValues['p(99)'],
      max: durationValues.max,
    },
    thresholds: {
      'http_req_failed rate<0.01': metrics.http_req_failed?.thresholds?.['rate<0.01']?.ok ?? null,
      'checks rate>0.99': metrics.checks?.thresholds?.['rate>0.99']?.ok ?? null,
      'http_req_duration p(95)<600': durationThresholds['p(95)<600']?.ok ?? null,
      'http_req_duration p(99)<1200': durationThresholds['p(99)<1200']?.ok ?? null,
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
