import { readFileSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { performance } from 'node:perf_hooks';

const dataPath = process.env.DWIA_BENCH_DATA_PATH;
const baseUrl = process.env.DWIA_BENCH_BASE_URL ?? 'http://127.0.0.1:8765';
const baseUrls = (process.env.DWIA_BENCH_BASE_URLS ?? baseUrl).split(',').map((url) => url.trim());
const password = 'DwiAssetsBench_2026';

if (!dataPath) {
  throw new Error('DWIA_BENCH_DATA_PATH must point to the seeded benchmark data.');
}

const { users } = JSON.parse(readFileSync(dataPath, 'utf8'));

function mergeCookies(existing, response) {
  const cookies = new Map(
    existing
      .split(';')
      .filter(Boolean)
      .map((cookie) => {
        const [name, ...value] = cookie.trim().split('=');
        return [name, value.join('=')];
      }),
  );

  for (const header of response.headers.getSetCookie()) {
    const [cookie] = header.split(';');
    const [name, ...value] = cookie.split('=');
    cookies.set(name, value.join('='));
  }

  return [...cookies.entries()].map(([name, value]) => `${name}=${value}`).join('; ');
}

function csrfToken(html) {
  const match = html.match(/name="_token"\s+value="([^"]+)"/);

  if (!match) {
    throw new Error('Could not read the CSRF field from the returned form.');
  }

  return match[1];
}

async function login(user, url) {
  let cookies = '';
  const loginPage = await fetch(`${url}/login`, { redirect: 'manual' });
  cookies = mergeCookies(cookies, loginPage);
  const token = csrfToken(await loginPage.text());
  const loginResponse = await fetch(`${url}/login`, {
    method: 'POST',
    redirect: 'manual',
    headers: {
      cookie: cookies,
      'content-type': 'application/x-www-form-urlencoded',
    },
    body: new URLSearchParams({
      _token: token,
      username: user.username,
      password,
    }),
  });
  cookies = mergeCookies(cookies, loginResponse);

  if (loginResponse.status !== 302 && loginResponse.status !== 303) {
    throw new Error(`Benchmark login failed with HTTP ${loginResponse.status}.`);
  }

  const confirmationPage = await fetch(`${url}/petugas/konfirmasi`, {
    headers: { cookie: cookies },
  });
  cookies = mergeCookies(cookies, confirmationPage);

  if (!confirmationPage.ok) {
    throw new Error(`Could not open the Petugas confirmation page (HTTP ${confirmationPage.status}).`);
  }

  return { baseUrl: url, cookies, token: csrfToken(await confirmationPage.text()), loans: user.loans };
}

async function lookupLoan(session, loan) {
  const start = performance.now();
  const response = await fetch(`${session.baseUrl}/petugas/konfirmasi`, {
    method: 'POST',
    redirect: 'manual',
    headers: {
      cookie: session.cookies,
      'content-type': 'application/x-www-form-urlencoded',
    },
    body: new URLSearchParams({
      _token: session.token,
      type: 'loan',
      qr_token: loan.confirmation_token,
    }),
  });
  session.cookies = mergeCookies(session.cookies, response);
  await response.arrayBuffer();

  if (response.status !== 302 && response.status !== 303) {
    throw new Error(`Transaction QR lookup failed with HTTP ${response.status}.`);
  }

  return {
    milliseconds: performance.now() - start,
    status: response.status,
  };
}

async function timedRequest(run) {
  const start = performance.now();
  const response = await run();
  await response.arrayBuffer();

  return {
    milliseconds: performance.now() - start,
    status: response.status,
  };
}

function percentile(samples, value) {
  const sorted = samples.toSorted((left, right) => left - right);

  return sorted[Math.ceil(value * sorted.length) - 1];
}

function summarize(results) {
  const samples = results.map((result) => result.milliseconds);
  const sorted = samples.toSorted((left, right) => left - right);

  return {
    samples: samples.length,
    min_ms: Number(sorted[0].toFixed(2)),
    median_ms: Number(percentile(samples, 0.5).toFixed(2)),
    p95_ms: Number(percentile(samples, 0.95).toFixed(2)),
    max_ms: Number(sorted.at(-1).toFixed(2)),
    http_statuses: results.reduce((counts, result) => {
      counts[result.status] = (counts[result.status] ?? 0) + 1;
      return counts;
    }, {}),
  };
}

if (process.env.DB_DATABASE !== 'dwiassets_test') {
  throw new Error('Refusing to benchmark unless DB_DATABASE is dwiassets_test.');
}

execFileSync('php', ['artisan', 'cache:clear', '--no-interaction'], { stdio: 'ignore' });
const sessions = [];

for (let index = 0; index < users.length; index++) {
  if (index > 0 && index % 4 === 0) {
    execFileSync('php', ['artisan', 'cache:clear', '--no-interaction'], { stdio: 'ignore' });
  }

  sessions.push(await login(users[index], baseUrls[index % baseUrls.length]));
}
const catalogResults = [];
const transactionQrLookupResults = [];
const handoffResults = [];

for (let round = 0; round < 10; round++) {
  const catalogBatch = await Promise.all(
    sessions.map((session) =>
      timedRequest(() =>
        fetch(`${session.baseUrl}/alat`, {
          headers: { cookie: session.cookies },
          redirect: 'manual',
        }),
      ),
    ),
  );
  catalogResults.push(...catalogBatch);

  const handoffBatch = await Promise.all(
    sessions.map((session) => {
      const loan = session.loans[round];

      return (async () => {
        const transactionQrLookup = await lookupLoan(session, loan);

        const handoff = await timedRequest(() =>
          fetch(`${session.baseUrl}/petugas/peminjaman/${loan.id}/serah-terima`, {
            method: 'POST',
            redirect: 'manual',
            headers: {
              cookie: session.cookies,
              'content-type': 'application/x-www-form-urlencoded',
            },
            body: new URLSearchParams({
              _token: session.token,
              tokens: loan.token,
            }),
          }),
        );

        return { transactionQrLookup, handoff };
      })();
    }),
  );
  transactionQrLookupResults.push(...handoffBatch.map((result) => result.transactionQrLookup));
  handoffResults.push(...handoffBatch.map((result) => result.handoff));
}

console.log(JSON.stringify({
  catalog: summarize(catalogResults),
  transaction_qr_lookup: summarize(transactionQrLookupResults),
  unit_scan_handoff_after_transaction_qr_lookup: summarize(handoffResults),
}, null, 2));
