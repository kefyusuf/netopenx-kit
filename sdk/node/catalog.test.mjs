import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { once } from 'node:events';
import { test } from 'node:test';
import { GatewayClient } from './index.js';

const sku = 'DEMO-SKU';
const card = { sku, name: 'Örnek ürün', barcode: '0123456789012', unit: 'ADET', active: true, attributes: { color: 'Blue' } };
const quote = {
  sku, quantity: 10, min_quantity: 10, unit: 'ADET', unit_price_minor: '9007199254740993',
  currency: 'TRY', vat_basis_points: 2000, vat_included: false,
  effective_at: '2020-01-01T00:00:00Z', valid_until: '2099-01-01T00:00:00Z',
};

async function local(t, handler) {
  const server = createServer((req, res) => {
    const [status, payload] = handler(req);
    res.writeHead(status, { 'Content-Type': 'application/json' });
    res.end(JSON.stringify(payload));
  });
  server.listen(0, '127.0.0.1');
  await once(server, 'listening');
  t.after(() => server.close());
  return new GatewayClient('http://127.0.0.1:' + server.address().port, 'demo-a');
}

test('product and quote use scoped GET and preserve exact text', async (t) => {
  const client = await local(t, (req) => {
    assert.equal(req.method, 'GET');
    assert.equal(req.headers.authorization, 'Bearer demo-a');
    if (req.url === '/v1/catalog/items/DEMO-SKU') return [200, card];
    assert.equal(req.url, '/v1/catalog/items/DEMO-SKU/price/10');
    return [200, quote];
  });
  assert.deepEqual(await client.product(sku), card);
  assert.deepEqual(await client.price(sku, 10), quote);
  await assert.rejects(client.price(sku, 1.5), { code: 'invalid_input' });
});

test('product object and quote invariants are checked at runtime', async (t) => {
  let body = { ...card, attributes: [] };
  const client = await local(t, () => [200, body]);
  await assert.rejects(client.product(sku), { code: 'invalid_response' });
  body = { ...quote, unit_price_minor: 9007199254740992 };
  await assert.rejects(client.price(sku, 10), { code: 'invalid_response' });
  body = { ...quote, min_quantity: 11 };
  await assert.rejects(client.price(sku, 10), { code: 'invalid_response' });
  body = { ...quote, valid_until: '2021-01-01T00:00:00Z' };
  await assert.rejects(client.price(sku, 10), { code: 'not_found' });
});
