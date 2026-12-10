import assert from 'node:assert/strict';
import { once } from 'node:events';
import { createServer } from 'node:http';
import { test } from 'node:test';
import { OrderLabClient } from '../order-lab.js';

const order = { reference: 'NODE-REF', sku: 'DEMO-SKU', quantity: 1, warehouse: 'W1' };

async function asClient(t, listener) {
  const server = createServer(listener);
  server.listen(0, '127.0.0.1');
  await once(server, 'listening');
  t.after(() => new Promise((done) => server.close(done)));
  return new OrderLabClient('http://127.0.0.1:' + server.address().port, 'demo-a');
}

test('a transport failure never retries a POST; caller reconciles with GET', async (t) => {
  const requests = [];
  const client = await asClient(t, async (req, res) => {
    requests.push([req.method, req.url]);
    assert.equal(req.headers.authorization, 'Bearer demo-a');
    if (req.method === 'POST') {
      const parts = [];
      for await (const bytes of req) parts.push(bytes);
      assert.deepEqual(JSON.parse(Buffer.concat(parts)), order);
      req.socket.destroy();
    } else {
      res.writeHead(200, { 'Content-Type': 'application/json' });
      res.end('{"status":"accepted","document":"SIM-000000000000002a"}');
    }
  });
  const result = await client.submit(order);
  assert.deepEqual(result, { status: 'unknown', reason: 'reconcile_required' });
  assert.equal(requests.length, 1);
  assert.deepEqual(await client.reconcile(order.reference), {
    status: 'accepted', document: 'SIM-000000000000002a',
  });
  assert.deepEqual(requests, [['POST', '/v1/simulation/orders'], ['GET', '/v1/simulation/orders/NODE-REF']]);
});

test('a disabled lab stays disabled; unknown fields do not get sent', async (t) => {
  let calls = 0;
  const client = await asClient(t, (req, res) => {
    calls += 1;
    req.resume();
    res.writeHead(503, { 'Content-Type': 'application/json' });
    res.end('{"code":"upstream_unavailable"}');
  });
  await assert.rejects(client.submit({ ...order, dealer: 'demo-b' }), { code: 'invalid_input' });
  assert.equal(calls, 0);
  await assert.rejects(client.submit(order), { code: 'upstream_unavailable' });
  assert.equal(calls, 1);
  assert.throws(() => new OrderLabClient('https://example.invalid', 'demo-a'), { code: 'invalid_config' });
});

test('post redirects and malformed success never become acceptance or trigger a resend', async (t) => {
  let calls = 0;
  const client = await asClient(t, (req, res) => {
    req.resume();
    calls += 1;
    if (calls === 1) {
      res.writeHead(307, { Location: '/v1/simulation/orders', 'Content-Type': 'application/json' });
      res.end('{}');
    } else {
      res.writeHead(200, { 'Content-Type': 'application/json' });
      res.end('{"status":"accepted","document":"UNVERIFIED"}');
    }
  });
  const unknown = { status: 'unknown', reason: 'reconcile_required' };
  assert.deepEqual(await client.submit(order), unknown);
  assert.equal(calls, 1);
  assert.deepEqual(await client.submit(order), unknown);
  assert.equal(calls, 2);
});
