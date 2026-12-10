import { request } from 'node:http';

const identifier = /^[A-Z0-9][A-Z0-9_-]{0,63}(?![\s\S])/;
const quantity = /^(?:0|[1-9][0-9]{0,17})\.[0-9]{3}(?![\s\S])/;
const observed = /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z(?![\s\S])/;
const errors = { 400: 'invalid_input', 401: 'unauthenticated', 404: 'not_found', 503: 'upstream_unavailable' };
const code = (s) => typeof s === 'string' && identifier.test(s);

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
    throw new GatewayError('invalid_input');
  } catch (err) {
    if (!(err instanceof GatewayError)) throw err;
    return [2, { code: err.code }];
  }
}
