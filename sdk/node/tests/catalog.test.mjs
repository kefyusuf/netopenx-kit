import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { once } from 'node:events';
import { test } from 'node:test';
import { GatewayClient } from '../index.js';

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

test('dealer orders honor date and portal filters without sending caller scope', async (t) => {
  const order = { reference: 'B2B-A-002', date: '2026-12-10', portal_approval: 'pending',
    erp_approval: 'not_submitted', fulfillment: 'not_started' };
  let payload = { orders: [order] };
  let calls = 0;
  const client = await local(t, (req) => {
    calls += 1;
    assert.equal(req.method, 'GET');
    assert.equal(req.headers.authorization, 'Bearer demo-a');
    assert.equal(req.url, '/v1/dealer/orders/2026-12-01/2026-12-10/pending');
    return [200, payload];
  });
  const pending = () => client.orders('2026-12-01', '2026-12-10', 'pending');
  assert.deepEqual(await pending(), payload);
  await assert.rejects(client.orders('2026-02-30', '2026-12-10'), { code: 'invalid_input' });
  await assert.rejects(client.orders('2026-12-11', '2026-12-10'), { code: 'invalid_input' });
  await assert.rejects(client.orders('2026-12-01', '2026-12-10', 'wrong'), { code: 'invalid_input' });
  assert.equal(calls, 1);
  for (const invalid of [
    { orders: [order, order] },
    { orders: [{ ...order, date: '2026-12-11' }] },
    { orders: [{ ...order, portal_approval: 'approved' }] },
    { orders: [{ ...order, erp_approval: 'unknown' }] },
    { orders: [{ ...order, account_code: 'foreign-placeholder' }] },
  ]) {
    payload = invalid;
    await assert.rejects(pending(), { code: 'invalid_response' });
  }
  payload = { orders: [] };
  assert.deepEqual(await pending(), payload);
});

test('dealer insights preserve minor units and reject numeric or wrong-currency responses', async (t) => {
  const base = { from: '2026-12-01', to: '2026-12-10', currency: 'TRY', opening_minor: '-1',
    closing_minor: '9007199254740993', movements: [], total_open_minor: '0', open_documents: [],
    top_products: [{ sku: 'DEMO-SKU', base_unit: 'ADET', net_base_milli: '9500' }] };
  let body = base;
  const client = await local(t, (req) => {
    assert.equal(req.method, 'GET');
    assert.equal(req.headers.authorization, 'Bearer demo-a');
    assert.equal(req.url, '/v1/dealer/insights/2026-12-01/2026-12-10/TRY');
    return [200, body];
  });
  const insights = () => client.insights('2026-12-01', '2026-12-10', 'TRY');
  assert.deepEqual(await insights(), base);
  for (const patch of [
    { closing_minor: 9007199254740992 },
    { currency: 'USD' },
    { open_documents: [{ document: 'INV-TODAY', due_date: '2026-12-10', open_minor: '1' }] },
    { top_products: [{ sku: 'DEMO-SKU', base_unit: 'ADET', net_base_milli: '0' }] },
  ]) {
    body = { ...base, ...patch };
    await assert.rejects(insights(), { code: 'invalid_response' });
  }
  await assert.rejects(client.insights('2026-12-01', '2026-12-10', 'EUR'), { code: 'invalid_input' });
});

test('credit previews reject write authorization and imprecise evidence', async (t) => {
  const good = { status: 'eligible', reason: 'within_limit', write_authorized: false,
    policy_version: 'demo-risk-v1', currency: 'TRY', gross_minor: '432000', available_credit_minor: '600000' };
  let payload = good;
  const client = await local(t, (req) => {
    assert.equal(req.url, '/v1/dealer/credit-preview/DEMO-SKU/3/W1');
    assert.equal(req.headers.authorization, 'Bearer demo-a');
    return [200, payload];
  });
  const preview = () => client.creditPreview('DEMO-SKU', 3, 'W1');
  assert.deepEqual(await preview(), good);
  for (const invalid of [{ write_authorized: true }, { gross_minor: 432000 }, { reason: 'insufficient_stock' }]) {
    payload = { ...good, ...invalid };
    await assert.rejects(preview(), { code: 'invalid_response' });
  }
  payload = { status: 'indeterminate', reason: 'stock_stale', write_authorized: false, policy_version: 'demo-risk-v1' };
  assert.deepEqual(await preview(), payload);
});
