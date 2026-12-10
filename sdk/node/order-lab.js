import { request } from 'node:http';
import { GatewayError } from './index.js';

const orderCode = (value) =>
  typeof value === 'string' && /^[A-Z0-9][A-Z0-9_-]{0,63}(?![\s\S])/.test(value);

const errorByStatus = {
  400: 'invalid_input', 401: 'unauthenticated', 404: 'not_found',
  405: 'method_not_allowed', 413: 'payload_too_large',
  415: 'unsupported_media_type', 503: 'upstream_unavailable',
};

function decodeOutcome(body, method) {
  const size = Object.keys(body).length;
  if (body.status === 'accepted' && size === 2 && typeof body.document === 'string' &&
      /^SIM-[a-f0-9]{16}(?![\s\S])/.test(body.document)) return body;
  if (body.status === 'no_local_record' && size === 1 && method === 'GET') return body;
  if (body.status === 'unknown' && size === 2 && body.reason === 'reconcile_required') return body;
  if (['denied', 'review_required', 'conflict'].includes(body.status) && size === 2 &&
      typeof body.reason === 'string' && /^[a-z][a-z_0-9]{0,63}(?![\s\S])/.test(body.reason)) return body;
  throw new GatewayError('invalid_response');
}

/** Synthetic, loopback-only order lab. Never use a live ERP endpoint here. */
export class OrderLabClient {
  #port;
  #token;

  constructor(url, token) {
    const m = typeof url === 'string' && /^http:\/\/127\.0\.0\.1:([1-9][0-9]{0,4})(?![\s\S])/.exec(url);
    if (!m || Number(m[1]) > 65535 || !['demo-a', 'demo-b'].includes(token)) {
      throw new GatewayError('invalid_config');
    }
    this.#port = Number(m[1]);
    this.#token = token;
  }

  async submit(order) {
    if (!order || typeof order !== 'object' || Array.isArray(order) || Object.keys(order).length !== 4 ||
        !orderCode(order.reference) || !orderCode(order.sku) || !orderCode(order.warehouse) ||
        !Number.isInteger(order.quantity) || order.quantity < 1 || order.quantity > 1000) {
      throw new GatewayError('invalid_input');
    }
    const body = JSON.stringify({
      reference: order.reference, sku: order.sku, quantity: order.quantity, warehouse: order.warehouse,
    });
    try {
      return await this.#send('POST', '/v1/simulation/orders', body);
    } catch (error) {
      if (error instanceof GatewayError && ['unreachable', 'invalid_response'].includes(error.code)) {
        // Dispatch may have succeeded. Never resend; reconcile by the original reference.
        return { status: 'unknown', reason: 'reconcile_required' };
      }
      throw error;
    }
  }

  async reconcile(reference) {
    if (!orderCode(reference)) throw new GatewayError('invalid_input');
    return this.#send('GET', '/v1/simulation/orders/' + reference);
  }

  #send(method, path, body) {
    const headers = { Authorization: 'Bearer ' + this.#token, Accept: 'application/json' };
    if (body !== undefined) {
      headers['Content-Type'] = 'application/json';
      headers['Content-Length'] = Buffer.byteLength(body);
    }
    return new Promise((resolve, reject) => {
      const fail = (code) => reject(new GatewayError(code));
      const req = request({
        hostname: '127.0.0.1', port: this.#port, path, method, headers, agent: false,
        signal: AbortSignal.timeout(3000),
      }, (res) => {
        if (String(res.headers['content-type'] ?? '').split(';')[0].trim().toLowerCase() !== 'application/json') {
          res.resume();
          return fail('invalid_response');
        }
        let size = 0;
        const parts = [];
        res.on('error', () => fail('unreachable'));
        res.on('data', (chunk) => {
          size += chunk.length;
          if (size > 4096) {
            fail('invalid_response');
            res.destroy();
          } else {
            parts.push(chunk);
          }
        });
        res.on('end', () => {
          try {
            const payload = JSON.parse(new TextDecoder('utf-8', { fatal: true }).decode(Buffer.concat(parts)));
            if (!payload || typeof payload !== 'object' || Array.isArray(payload)) return fail('invalid_response');
            if (res.statusCode !== 200) {
              const expected = errorByStatus[res.statusCode];
              return fail(expected && Object.keys(payload).length === 1 && payload.code === expected ?
                expected : 'invalid_response');
            }
            resolve(decodeOutcome(payload, method));
          } catch {
            fail('invalid_response');
          }
        });
      });
      req.on('error', () => fail('unreachable'));
      req.end(body);
    });
  }
}
