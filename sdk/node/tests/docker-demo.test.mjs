import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { once } from 'node:events';
import { request } from 'node:http';
import { createServer } from 'node:net';
import { setTimeout as delay } from 'node:timers/promises';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';

const repository = fileURLToPath(new URL('../../../', import.meta.url));

async function freePort() {
  const s = createServer();
  s.listen(0, '127.0.0.1');
  await once(s, 'listening');
  const { port } = s.address();
  await new Promise((resolve) => s.close(resolve));
  return port;
}

function read(port, path, { host, method = 'GET' } = {}) {
  return new Promise((resolve, reject) => {
    const req = request({ host: '127.0.0.1', port, path, method, signal: AbortSignal.timeout(1000),
      headers: host ? { Host: host } : {} }, async (res) => {
      try {
        const chunks = [];
        for await (const chunk of res) chunks.push(chunk);
        resolve({ status: res.statusCode, body: Buffer.concat(chunks).toString() });
      } catch (error) { reject(error); }
    });
    req.on('error', reject);
    req.end();
  });
}

test('the container launcher exposes only the local read-only dashboard and shuts down both services', async () => {
  const ports = new Set();
  while (ports.size < 3) ports.add(await freePort());
  const [fixture, panel, edge] = ports;
  const host = '127.0.0.1:' + panel;
  const runner = spawn(process.execPath, ['sdk/node/examples/dealer-panel/docker/launch.mjs'], {
    cwd: repository,
    env: { ...process.env, NETOPENX_DEMO_EDGE_HOST: '127.0.0.1', NETOPENX_DEMO_EDGE_PORT: String(edge),
      NETOPENX_DEMO_GATEWAY_PORT: String(fixture), NETOPENX_PANEL_PORT: String(panel) },
    stdio: ['ignore', 'pipe', 'pipe'],
  });
  let logs = '';
  for (const stream of [runner.stdout, runner.stderr]) stream.on('data', (chunk) => { logs += chunk; });
  const closed = once(runner, 'exit');
  try {
    let response;
    for (let i = 0; i < 50; i++) {
      assert.equal(runner.exitCode, null, logs);
      response = await read(edge, '/', { host }).catch(() => undefined);
      if (response?.status === 200) break;
      await delay(50);
    }
    assert.equal(response?.status, 200, logs);
    assert.match(response.body, /B2B-A-002/);
    assert.match(response.body, /1\.100,00 TL/);
    assert.equal((await read(edge, '/', { host: 'unrelated.invalid' })).status, 404);
    assert.equal((await read(edge, '/', { host, method: 'POST' })).status, 405);
    assert.equal((await read(edge, '/v1/simulation/orders', { host, method: 'POST' })).status, 404);
    assert.equal((await read(edge, '/risk', { host })).status, 503);
    assert.equal((await read(fixture, '/v1/health')).status, 200);
  } finally {
    if (runner.exitCode === null) runner.kill('SIGTERM');
    await closed;
  }
  for (const port of [edge, panel, fixture]) {
    await assert.rejects(read(port, '/'), { code: 'ECONNREFUSED' });
  }
});
