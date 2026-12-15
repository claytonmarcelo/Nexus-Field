import http from 'k6/http';
import { check, sleep } from 'k6';

/**
 * NEXUS-FIELD — Teste de Carga, Readiness e Rate Limiting (k6)
 * Execução:
 *   BASE_URL=https://seu-dominio.vercel.app k6 run scripts/security/k6-load-test.js
 */
export const options = {
  stages: [
    { duration: '15s', target: 10 },
    { duration: '30s', target: 25 },
    { duration: '15s', target: 0 },
  ],
  thresholds: {
    http_req_failed: ['rate<0.05'],
    http_req_duration: ['p(95)<1500'],
  },
};

const BASE_URL = __ENV.BASE_URL || 'http://127.0.0.1:8000';

export default function () {
  const home = http.get(`${BASE_URL}/`);
  check(home, {
    'home 200': (r) => r.status === 200,
    'headers presentes': (r) =>
      r.headers['X-Content-Type-Options'] === 'nosniff' &&
      r.headers['X-Frame-Options'] === 'DENY',
  });

  const ready = http.get(`${BASE_URL}/health/readiness`);
  check(ready, {
    'readiness 200 ou 429': (r) => r.status === 200 || r.status === 429,
  });

  sleep(1);
}
