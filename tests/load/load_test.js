// Load test cho bản demo Restaurant Management & AI (chỉ GET an toàn).
// Cài: npm install autocannon
// Chạy: node load_test.js
// Biến môi trường: BASE_URL, CONCURRENCY, DURATION, OUT
const autocannon = require('autocannon');
const fs = require('fs');
const path = require('path');

const BASE = (process.env.BASE_URL || 'https://rma-gray.vercel.app/').replace(/\/$/, '');
const CONCURRENCY = Number(process.env.CONCURRENCY || 30);
const DURATION = Number(process.env.DURATION || 90);
const WARMUP = Number(process.env.WARMUP || 3);
const OUT = process.env.OUT || path.join(__dirname, '..', 'evidence', 'load', 'load_results.json');

const targets = [
  { name: 'home', url: BASE + '/' },
  { name: 'menu', url: BASE + '/menu' },
  { name: 'api_menu', url: BASE + '/api/menu' },
];

function warmup(target) {
  return new Promise((resolve) => {
    let left = WARMUP;
    const next = () => {
      if (left-- <= 0) return resolve();
      fetch(target.url, { headers: {
        accept: 'text/html,application/json;q=0.9,*/*;q=0.8',
        'user-agent': 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36',
      }, signal: AbortSignal.timeout(30000) })
        .catch(() => {})
        .finally(next);
    };
    next();
  });
}

function run(target) {
  return new Promise((resolve, reject) => {
    autocannon({
      url: target.url,
      connections: CONCURRENCY,
      duration: DURATION,
      timeout: 30,
      headers: {
        accept: 'text/html,application/json;q=0.9,*/*;q=0.8',
        'user-agent': 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36',
      },
    }, (err, res) => {
      if (err) return reject(err);
      resolve({
        name: target.name,
        url: target.url,
        concurrency: CONCURRENCY,
        durationSeconds: DURATION,
        durationActual: res.duration,
        requests: res.requests,
        latency: res.latency,
        throughput: res.throughput,
        statusCodeStats: res.statusCodeStats,
        errors: res.errors,
        timeouts: res.timeouts,
        non2xx: res.non2xx,
        start: res.start,
        finish: res.finish,
      });
    });
  });
}

(async () => {
  const results = [];
  for (const t of targets) {
    console.log(`==> ${t.name}: ${t.url} (${CONCURRENCY} connections, ${DURATION}s)`);
    if (WARMUP > 0) {
      console.log(`    warming up with ${WARMUP} sequential request(s)...`);
      await warmup(t);
    }
    const row = await run(t);
    row.warmupRequests = WARMUP;
    results.push(row);
    console.log(JSON.stringify({
      name: row.name,
      requests: row.requests && row.requests.total,
      sent: row.requests && row.requests.sent,
      status: row.statusCodeStats,
      latencyP50: row.latency && row.latency.p50,
      latencyP90: row.latency && row.latency.p90,
      latencyP99: row.latency && row.latency.p99,
      timeouts: row.timeouts,
      errors: row.errors,
    }, null, 2));
  }
  fs.mkdirSync(path.dirname(OUT), { recursive: true });
  fs.writeFileSync(OUT, JSON.stringify({
    generatedAt: new Date().toISOString(),
    baseUrl: BASE,
    concurrency: CONCURRENCY,
    durationSeconds: DURATION,
    results,
  }, null, 2));
  console.log('Saved:', OUT);
})().catch((err) => { console.error(err); process.exit(1); });
