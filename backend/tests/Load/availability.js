// Prueba de carga F1: disponibilidad pública p95 < 300 ms (RNF-02, T-171).
//
// Ejecutar desde backend/tests/Load (donde vive load-fixture.json):
//   k6 run availability.js
//   BASE_URL=http://127.0.0.1:8000 AVAILABILITY_RATE=50 AVAILABILITY_DURATION=20s \
//     K6_SUMMARY_PATH=../../../docs/status/evidence/E-07/load-availability-summary.json \
//     k6 run availability.js
//
// Variables:
//   BASE_URL                (http://127.0.0.1:8000)
//   LOAD_FIXTURE            (./load-fixture.json)
//   AVAILABILITY_RATE       (50) peticiones por segundo
//   AVAILABILITY_DURATION   (20s)
//   AVAILABILITY_PRE_VUS    (20)
//   AVAILABILITY_MAX_VUS    (50)
//   K6_SUMMARY_PATH         (opcional) ruta del resumen JSON de evidencia
import http from 'k6/http';
import exec from 'k6/execution';
import { check } from 'k6';

const fixture = JSON.parse(open(__ENV.LOAD_FIXTURE || './load-fixture.json'));
const baseUrl = (__ENV.BASE_URL || 'http://127.0.0.1:8000').replace(/\/$/, '');
const rate = Number(__ENV.AVAILABILITY_RATE || 50);
const duration = __ENV.AVAILABILITY_DURATION || '20s';
const preAllocatedVUs = Number(__ENV.AVAILABILITY_PRE_VUS || 20);
const maxVUs = Number(__ENV.AVAILABILITY_MAX_VUS || 50);

export const options = {
  scenarios: {
    availability: {
      executor: 'constant-arrival-rate',
      rate,
      timeUnit: '1s',
      duration,
      preAllocatedVUs,
      maxVUs,
      tags: { endpoint: 'availability' },
    },
  },
  thresholds: {
    http_req_failed: ['rate<0.01'],
    checks: ['rate>0.99'],
    'http_req_duration{endpoint:availability}': ['p(95)<300', 'p(99)<600'],
  },
  summaryTrendStats: ['avg', 'min', 'med', 'max', 'p(90)', 'p(95)', 'p(99)'],
};

export default function () {
  const tenants = fixture.tenants;
  const index = exec.scenario.iterationInTest % tenants.length;
  const tenant = tenants[index];
  const url =
    `${baseUrl}/api/v1/public/availability?service_ids%5B%5D=${tenant.service_id}` +
    `&barber_id=${tenant.barber_id}&date=${fixture.date}`;

  const response = http.get(url, {
    headers: { Host: tenant.domain },
    tags: { endpoint: 'availability', tenant: tenant.domain },
  });

  let slotCount = 0;
  try {
    const body = response.json();
    slotCount = Array.isArray(body?.data?.slots) ? body.data.slots.length : 0;
  } catch (_error) {
    slotCount = 0;
  }

  check(response, {
    'availability responde 200': (r) => r.status === 200,
    'availability devuelve franjas': () => slotCount > 0,
  });
}

export function handleSummary(data) {
  const metrics = data.metrics;
  const durationMetric = metrics['http_req_duration{endpoint:availability}'] ?? metrics.http_req_duration;
  const durationValues = durationMetric.values;
  const durationThresholds = durationMetric.thresholds ?? {};
  const failed = metrics.http_req_failed ? metrics.http_req_failed.values.rate : null;
  const checksRate = metrics.checks ? metrics.checks.values.rate : null;
  const iterations = metrics.iterations ? metrics.iterations.values.count : 0;

  const compact = {
    metric: 'availability',
    base_url: baseUrl,
    fixture_date: fixture.date,
    tenants: fixture.tenants.length,
    rate_per_second: rate,
    duration,
    iterations,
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
      'http_req_duration p(95)<300': durationThresholds['p(95)<300']?.ok ?? null,
      'http_req_duration p(99)<600': durationThresholds['p(99)<600']?.ok ?? null,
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
