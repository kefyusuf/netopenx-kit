import { request } from 'node:http';

const identifier = /^[A-Z0-9][A-Z0-9_-]{0,63}(?![\s\S])/;
const quantity = /^(?:0|[1-9][0-9]{0,17})\.[0-9]{3}(?![\s\S])/;
const observed = /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z(?![\s\S])/;
const errors = { 400: 'invalid_input', 401: 'unauthenticated', 404: 'not_found', 503: 'upstream_unavailable' };
const code = (s) => typeof s === 'string' && identifier.test(s);

const unitPrice = /^(?:0|[1-9][0-9]{0,17})(?![\s\S])/;
const currencyCode = /^[A-Z]{3}(?![\s\S])/;
const barcode = /^[0-9]{1,32}(?![\s\S])/;
const attributeKey = /^[a-z][a-z0-9_-]{0,31}(?![\s\S])/;
const text = (value) => typeof value === 'string' && value.trim() !== '' && Array.from(value).length <= 200;
const wholeQuantity = (value) => Number.isInteger(value) && value >= 1 && value <= 1000000;
const utc = (value) => typeof value === 'string' && observed.test(value) &&
  Number.isFinite(Date.parse(value)) && new Date(value).toISOString() === value.slice(0, -1) + '.000Z';

const orderFilters = ['all', 'pending', 'approved', 'rejected'];
const portalStates = orderFilters.slice(1);
const erpStates = ['not_submitted', ...portalStates];
const fulfillmentStates = ['not_started', 'partial', 'delivered'];
function calendarDate(value) {
  if (typeof value !== 'string' || !/^(?!0000)[0-9]{4}-[0-9]{2}-[0-9]{2}(?![\s\S])/.test(value)) return false;
  const date = new Date(value + 'T00:00:00Z');
  return Number.isFinite(date.getTime()) && date.toISOString().slice(0, 10) === value;
}

const signedMinor = /^(?:0|-?[1-9][0-9]{0,17})(?![\s\S])/;
const positiveText = /^[1-9][0-9]{0,17}(?![\s\S])/;
const matches = (value, pattern) => typeof value === 'string' && pattern.test(value);
const shape = (value, size) => value !== null && typeof value === 'object' &&
  !Array.isArray(value) && Object.keys(value).length === size;

export class GatewayError extends Error {
  constructor(code) {
    super(code);
    this.name = 'GatewayError';
    this.code = code;
  }
}

export class GatewayClient {
  #port;
  #token;

  constructor(baseUrl, token = '') {
    const match = typeof baseUrl === 'string' && /^http:\/\/127\.0\.0\.1:([1-9][0-9]{0,4})(?![\s\S])/.exec(baseUrl);
    if (!match || Number(match[1]) > 65535 || typeof token !== 'string' || !/^[A-Za-z0-9_-]{0,64}(?![\s\S])/.test(token)) {
      throw new GatewayError('invalid_config');
    }
    this.#port = Number(match[1]);
    this.#token = token;
  }

  async health() {
    const body = await this.#get('/v1/health', false);
    if (Object.keys(body).length !== 2 || body.status !== 'ok' || body.component !== 'gateway') {
      throw new GatewayError('invalid_response');
    }
    return body;
  }

  async stock(sku, warehouse) {
    if (!code(sku) || !code(warehouse)) throw new GatewayError('invalid_input');
    const body = await this.#get('/v1/catalog/items/' + sku + '/warehouses/' + warehouse + '/stock', true);
    if (Object.keys(body).length !== 5 || body.sku !== sku || body.warehouse !== warehouse ||
        !code(body.unit) || typeof body.available_quantity !== 'string' || !quantity.test(body.available_quantity) ||
        typeof body.observed_at !== 'string' || !observed.test(body.observed_at) ||
        !Number.isFinite(Date.parse(body.observed_at)) ||
        new Date(body.observed_at).toISOString() !== body.observed_at.slice(0, -1) + '.000Z') {
      throw new GatewayError('invalid_response');
    }
    return body;
  }

  async product(sku) {
    if (!code(sku)) throw new GatewayError('invalid_input');
    const body = await this.#get('/v1/catalog/items/' + sku, true);
    const attributes = body.attributes;
    if (Object.keys(body).length !== 6 || body.sku !== sku || !text(body.name) ||
        !(body.barcode === null || (typeof body.barcode === 'string' && barcode.test(body.barcode))) ||
        !code(body.unit) || typeof body.active !== 'boolean' || !attributes ||
        typeof attributes !== 'object' || Array.isArray(attributes) || Object.keys(attributes).length > 16 ||
        !Object.entries(attributes).every(([key, value]) => attributeKey.test(key) && text(value))) {
      throw new GatewayError('invalid_response');
    }
    return body;
  }

  async price(sku, count) {
    if (!code(sku) || !wholeQuantity(count)) throw new GatewayError('invalid_input');
    const body = await this.#get('/v1/catalog/items/' + sku + '/price/' + String(count), true);
    if (Object.keys(body).length !== 10 || body.sku !== sku || body.quantity !== count ||
        !wholeQuantity(body.min_quantity) || body.min_quantity > count || !code(body.unit) ||
        typeof body.unit_price_minor !== 'string' || !unitPrice.test(body.unit_price_minor) ||
        typeof body.currency !== 'string' || !currencyCode.test(body.currency) ||
        !Number.isInteger(body.vat_basis_points) || body.vat_basis_points < 0 || body.vat_basis_points > 10000 ||
        typeof body.vat_included !== 'boolean' || !utc(body.effective_at) || !utc(body.valid_until) ||
        body.effective_at >= body.valid_until) {
      throw new GatewayError('invalid_response');
    }
    const now = Date.now();
    if (now < Date.parse(body.effective_at) || now >= Date.parse(body.valid_until)) throw new GatewayError('not_found');
    return body;
  }

  async orders(from, to, approval = 'all') {
    if (!calendarDate(from) || !calendarDate(to) || from > to || !orderFilters.includes(approval)) {
      throw new GatewayError('invalid_input');
    }
    const body = await this.#get('/v1/dealer/orders/' + from + '/' + to + '/' + approval, true);
    if (Object.keys(body).length !== 1 || !Array.isArray(body.orders)) {
      throw new GatewayError('invalid_response');
    }
    const seen = new Set();
    let previous = '';
    for (const order of body.orders) {
      if (!order || typeof order !== 'object' || Object.keys(order).length !== 5 ||
          !code(order.reference) || !calendarDate(order.date) || order.date < from || order.date > to ||
          !portalStates.includes(order.portal_approval) || !erpStates.includes(order.erp_approval) ||
          !fulfillmentStates.includes(order.fulfillment) ||
          (approval !== 'all' && order.portal_approval !== approval)) {
        throw new GatewayError('invalid_response');
      }
      const key = order.date + '/' + order.reference;
      if (seen.has(order.reference) || (previous && key >= previous)) {
        throw new GatewayError('invalid_response');
      }
      seen.add(order.reference);
      previous = key;
    }
    return body;
  }

  async insights(from, to, currency) {
    if (!calendarDate(from) || !calendarDate(to) || from > to || !['TRY', 'USD'].includes(currency)) {
      throw new GatewayError('invalid_input');
    }
    const body = await this.#get('/v1/dealer/insights/' + from + '/' + to + '/' + currency, true);
    if (!shape(body, 9) || body.from !== from || body.to !== to || body.currency !== currency ||
        !matches(body.opening_minor, signedMinor) || !matches(body.closing_minor, signedMinor) ||
        !matches(body.total_open_minor, unitPrice) || !Array.isArray(body.movements) ||
        !Array.isArray(body.open_documents) || !Array.isArray(body.top_products) || body.top_products.length > 5 ||
        !body.movements.every((x) => shape(x, 5) && code(x.document) && calendarDate(x.date) &&
          x.date >= from && x.date <= to && matches(x.debit_minor, unitPrice) &&
          matches(x.credit_minor, unitPrice) && matches(x.balance_minor, signedMinor)) ||
        !body.open_documents.every((x) => shape(x, 3) && code(x.document) && calendarDate(x.due_date) &&
          x.due_date > to && matches(x.open_minor, positiveText)) ||
        !body.top_products.every((x) => shape(x, 3) && code(x.sku) && code(x.base_unit) &&
          matches(x.net_base_milli, positiveText))) {
      throw new GatewayError('invalid_response');
    }
    return body;
  }

  async dealerProfile() {
    const body = await this.#get('/v1/dealer/profile', true);
    if (!shape(body, 5) || !code(body.dealer_id) || !code(body.account_code) ||
        !text(body.display_name) || typeof body.active !== 'boolean' || !code(body.payment_terms_code)) {
      throw new GatewayError('invalid_response');
    }
    return body;
  }

  async creditPreview(sku, quantity, warehouse) {
    if (!code(sku) || !wholeQuantity(quantity) || !code(warehouse)) {
      throw new GatewayError('invalid_input');
    }
    const body = await this.#get('/v1/dealer/credit-preview/' + sku + '/' + quantity + '/' + warehouse, true);
    const { status, reason } = body;
    const evidence = reason === 'within_limit' || reason === 'credit_limit_exceeded';
    const knownDecision = (status === 'eligible' && reason === 'within_limit') ||
      (status === 'denied' && ['credit_limit_exceeded', 'dealer_inactive', 'insufficient_stock'].includes(reason)) ||
      (status === 'review_required' && reason === 'credit_limit_exceeded') ||
      (status === 'indeterminate' && matches(reason, /^(dealer|stock|price|risk)_[a-z_]{1,60}(?![\s\S])/));
    // A false write flag is part of the contract, never merely a display convention.
    if (!knownDecision || body.write_authorized !== false || !matches(body.policy_version, /^demo-risk-v[1-9][0-9]*(?![\s\S])/) ||
        !shape(body, evidence ? 7 : 4) ||
        (evidence && (body.currency !== 'TRY' || !matches(body.gross_minor, unitPrice) ||
          !matches(body.available_credit_minor, unitPrice)))) {
      throw new GatewayError('invalid_response');
    }
    return body;
  }

  #get(path, protectedRead) {
    const headers = { Accept: 'application/json' };
    if (protectedRead && this.#token) headers.Authorization = 'Bearer ' + this.#token;
    return new Promise((resolve, reject) => {
      const fail = (kind) => reject(new GatewayError(kind));
      const req = request({
        hostname: '127.0.0.1', port: this.#port, path, method: 'GET', headers,
        agent: false, signal: AbortSignal.timeout(1500),
      }, (res) => {
        const chunks = [];
        let length = 0;
        res.on('error', () => fail('unreachable'));
        res.on('data', (chunk) => {
          length += chunk.length;
          if (length > 16384) {
            fail('invalid_response');
            res.destroy();
            return;
          }
          chunks.push(chunk);
        });
        res.on('end', () => {
          const media = String(res.headers['content-type'] ?? '').split(';')[0].trim().toLowerCase();
          if (media !== 'application/json') return fail('invalid_response');
          try {
            const body = JSON.parse(new TextDecoder('utf-8', { fatal: true }).decode(Buffer.concat(chunks)));
            if (!body || typeof body !== 'object' || Array.isArray(body)) return fail('invalid_response');
            if (res.statusCode === 200) return resolve(body);
            const expected = errors[res.statusCode];
            return fail(expected && Object.keys(body).length === 1 && body.code === expected ? expected : 'invalid_response');
          } catch {
            return fail('invalid_response');
          }
        });
      });
      req.on('error', () => fail('unreachable'));
      req.end();
    });
  }
}

export async function runGatewayCommand(args, url, token) {
  try {
    const client = new GatewayClient(url, token);
    if (args.length === 1 && args[0] === 'health') return [0, await client.health()];
    if (args.length === 3 && args[0] === 'stock') return [0, await client.stock(args[1], args[2])];
    if (args.length === 2 && args[0] === 'product') return [0, await client.product(args[1])];
    if (args.length === 3 && args[0] === 'price' && /^[1-9][0-9]{0,6}(?![\s\S])/.test(args[2])) {
      return [0, await client.price(args[1], Number(args[2]))];
    }
    throw new GatewayError('invalid_input');
  } catch (err) {
    if (!(err instanceof GatewayError)) throw err;
    return [2, { code: err.code }];
  }
}
