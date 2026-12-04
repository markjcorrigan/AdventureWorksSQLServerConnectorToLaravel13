// One endpoint, constant virtual users. Usage (from project root):
//   tools\k6\k6.exe run -e TARGET=orders_p1 -e VUS=16 -e DURATION=15s load/endpoint.js
import http from 'k6/http';
import { check } from 'k6';
import { Trend, Rate } from 'k6/metrics';

const BASE = __ENV.BASE || 'http://127.0.0.1:8081';
const TARGET = __ENV.TARGET || 'health';
const failed = new Rate('lab_failed');
const dur = new Trend('lab_duration', true);

const rnd = (a, b) => Math.floor(Math.random() * (b - a + 1)) + a;
const names = ['smith', 'garcia', 'johnson', 'martin', 'lee', 'brown', 'wilson', 'taylor', 'clark', 'young'];

const targets = {
  health:               () => http.get(`${BASE}/api/full/health`),
  health_retry:         () => http.get(`${BASE}/api/full/health?retry=1`),
  orders_p1:            () => http.get(`${BASE}/api/full/orders?page=1&per_page=20&sort=OrderDate&dir=desc`),
  orders_p1_simple:     () => http.get(`${BASE}/api/full/orders?page=1&per_page=20&sort=OrderDate&dir=desc&simple=1`),
  orders_deep:          () => http.get(`${BASE}/api/full/orders?page=1500&per_page=20&sort=OrderDate&dir=desc`),
  orders_deep_simple:   () => http.get(`${BASE}/api/full/orders?page=1500&per_page=20&sort=OrderDate&dir=desc&simple=1`),
  orders_search:        () => http.get(`${BASE}/api/full/orders?search=SO${rnd(43, 75)}&per_page=20`),
  order_detail:         () => http.get(`${BASE}/api/full/orders/${rnd(43659, 75123)}`, { tags: { name: 'order_detail' } }),
  people_prefix:        () => http.get(`${BASE}/api/full/people?q=${names[rnd(0, 9)]}&prefix=1`, { tags: { name: 'people_prefix' } }),
  people_contains:      () => http.get(`${BASE}/api/full/people?q=${names[rnd(0, 9)]}`, { tags: { name: 'people_contains' } }),
  top_products:         () => http.get(`${BASE}/api/full/report/top-products?limit=10`),
  sales_by_month:       () => http.get(`${BASE}/api/full/report/sales-by-month`),
  sales_by_month_cache: () => http.get(`${BASE}/api/full/report/sales-by-month?cached=1`),
  write:                () => http.post(`${BASE}/api/full/writes`, JSON.stringify({ worker: __VU, payload: `iter ${__ITER}` }), { headers: { 'Content-Type': 'application/json', Accept: 'application/json' } }),
  slow_200:             () => http.get(`${BASE}/api/full/slow?ms=200`),
  page_orders:          () => http.get(`${BASE}/full/orders`),
  page_products:        () => http.get(`${BASE}/products`),
};

export const options = {
  scenarios: { load: { executor: 'constant-vus', vus: Number(__ENV.VUS || 10), duration: __ENV.DURATION || '15s', gracefulStop: '10s' } },
  summaryTrendStats: ['avg', 'med', 'p(90)', 'p(95)', 'p(99)', 'max'],
  discardResponseBodies: true,
};

export default function () {
  const res = targets[TARGET]();
  const ok = check(res, { 'status 2xx': (r) => r.status >= 200 && r.status < 300 });
  failed.add(!ok);
  dur.add(res.timings.duration);
}

export function handleSummary(data) {
  const m = data.metrics;
  const row = {
    target: TARGET, vus: Number(__ENV.VUS || 10), duration: __ENV.DURATION || '15s',
    requests: m.http_reqs.values.count, rps: Number(m.http_reqs.values.rate.toFixed(1)),
    avg_ms: Number(m.http_req_duration.values.avg.toFixed(1)), p50_ms: Number(m.http_req_duration.values.med.toFixed(1)),
    p95_ms: Number(m.http_req_duration.values['p(95)'].toFixed(1)), p99_ms: Number(m.http_req_duration.values['p(99)'].toFixed(1)),
    max_ms: Number(m.http_req_duration.values.max.toFixed(1)),
    failed_pct: Number((100 * (m.lab_failed ? m.lab_failed.values.rate : 0)).toFixed(2)),
  };
  const out = {};
  out[`load/results/${__ENV.TAG || 'run'}-${TARGET}-${row.vus}vu.json`] = JSON.stringify(row);
  out.stdout = `${TARGET.padEnd(22)} ${String(row.vus).padStart(4)} VU  ${String(row.rps).padStart(8)} rps  avg ${String(row.avg_ms).padStart(8)}  p95 ${String(row.p95_ms).padStart(8)}  p99 ${String(row.p99_ms).padStart(8)}  max ${String(row.max_ms).padStart(8)} ms  failed ${row.failed_pct}%\n`;
  return out;
}
