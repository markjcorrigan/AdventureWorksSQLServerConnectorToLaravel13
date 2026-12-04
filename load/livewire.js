// Signed-in Livewire user journey: login once per virtual user, then page load + search + sort + next page.
//   tools\k6\k6.exe run -e VUS=16 -e DURATION=30s -e LOGIN_EMAIL=... -e LOGIN_PASSWORD=... load/livewire.js
import http from 'k6/http';
import { check } from 'k6';
import { Trend, Rate, Counter } from 'k6/metrics';

const BASE = __ENV.BASE || 'http://127.0.0.1:8081';
const PAGE = __ENV.PAGE || '/full/orders';
const T = { login: new Trend('t_login', true), page: new Trend('t_page_get', true), search: new Trend('t_search', true), sort: new Trend('t_sort', true), next: new Trend('t_next_page', true) };
const failed = new Rate('lab_failed');
const loggedIn = new Counter('logins');

export const options = {
  noCookiesReset: true,   // k6 clears cookies between iterations by default; the session must survive
  scenarios: { journey: { executor: 'constant-vus', vus: Number(__ENV.VUS || 16), duration: __ENV.DURATION || '30s', gracefulStop: '15s' } },
  summaryTrendStats: ['avg', 'med', 'p(95)', 'p(99)', 'max'],
};

const decode = (s) => s.replace(/&quot;/g, '"').replace(/&#039;/g, "'").replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;/g, '&');

function parse(html, componentName) {
  const csrf = (html.match(/data-csrf="([^"]+)"/) || [])[1];
  const uri = decode((html.match(/data-update-uri="([^"]+)"/) || [])[1] || '');
  let snapshot = null;
  for (const m of html.matchAll(/wire:snapshot="([^"]*)"/g)) {
    const raw = decode(m[1]);
    try { if (JSON.parse(raw).memo.name === componentName) { snapshot = raw; break; } } catch (e) {}
  }
  return { csrf, uri, snapshot };
}

function update(ctx, updates, calls, trend, label) {
  const body = JSON.stringify({ _token: ctx.csrf, components: [{ snapshot: ctx.snapshot, updates, calls }] });
  const res = http.post(ctx.uri, body, { headers: { 'Content-Type': 'application/json', 'X-Livewire': 'true', Accept: 'application/json' }, tags: { name: label } });
  trend.add(res.timings.duration);
  let ok = res.status === 200;
  if (ok) {
    try { const c = JSON.parse(res.body).components[0]; if (c.snapshot) ctx.snapshot = c.snapshot; } catch (e) { ok = false; }
  }
  failed.add(!ok);
  return res;
}

let signedIn = false;

export default function () {
  if (!signedIn) {
    const g = http.get(`${BASE}/login`, { tags: { name: 'login_page' } });
    const ctx = parse(g.body, 'auth.login');
    const r = update(ctx, { email: __ENV.LOGIN_EMAIL, password: __ENV.LOGIN_PASSWORD }, [{ path: '', method: 'login', params: [] }], T.login, 'login');
    signedIn = check(r, { 'login redirected': (x) => x.status === 200 && x.body.indexOf('redirect') !== -1 });
    if (signedIn) loggedIn.add(1);
    return;
  }
  const res = http.get(`${BASE}${PAGE}`, { tags: { name: 'page' } });
  T.page.add(res.timings.duration);
  const ok = check(res, { 'page 200': (r) => r.status === 200 });
  failed.add(!ok);
  if (!ok) return;
  const name = PAGE.indexOf('full') >= 0 ? 'full.orders' : PAGE.replace('/', '');
  const ctx = parse(res.body, name);
  if (!ctx.snapshot) { if (__ENV.DEBUG) console.log('no snapshot; csrf=' + !!ctx.csrf + ' uri=' + ctx.uri + ' len=' + res.body.length + ' head=' + res.body.substring(0, 80)); failed.add(true); return; }
  update(ctx, { search: `SO${43 + Math.floor(Math.random() * 30)}` }, [], T.search, 'search');
  update(ctx, { search: '' }, [{ path: '', method: 'sortBy', params: ['TotalDue'] }], T.sort, 'sort');
  update(ctx, {}, [{ path: '', method: 'nextPage', params: [] }], T.next, 'next_page');
}

export function handleSummary(data) {
  const m = data.metrics, f = (t) => (m[t] && m[t].values) ? `avg ${m[t].values.avg.toFixed(0).padStart(5)}  p95 ${m[t].values['p(95)'].toFixed(0).padStart(5)}  max ${m[t].values.max.toFixed(0).padStart(5)} ms` : 'n/a';
  const out = `${__ENV.TAG || 'livewire'} ${PAGE} ${__ENV.VUS || 16} VU  requests ${m.http_reqs.values.count} (${m.http_reqs.values.rate.toFixed(0)}/s)  logins ${m.logins ? m.logins.values.count : 0}  failed ${(100 * m.lab_failed.values.rate).toFixed(2)}%\n` +
    `   page GET   ${f('t_page_get')}\n   search     ${f('t_search')}\n   sort       ${f('t_sort')}\n   next page  ${f('t_next_page')}\n   login      ${f('t_login')}\n`;
  return { stdout: out, [`load/results/${__ENV.TAG || 'livewire'}-${PAGE.replace(/\//g, '_')}-${__ENV.VUS || 16}vu.txt`]: out };
}
