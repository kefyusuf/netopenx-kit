import { pathToFileURL } from 'node:url';
import { GatewayClient, GatewayError } from '../../index.js';
import { OrderLabClient } from '../../order-lab.js';

const arity = new Map([
  ['health', 0], ['catalog', 1], ['stock', 2], ['price', 2],
  ['orders', 3], ['insights', 3], ['profile', 0], ['credit-preview', 3],
  ['submit', 4], ['reconcile', 1],
]);

function quantity(raw) {
  if (!/^[1-9][0-9]{0,6}(?![\s\S])/.test(raw)) throw new GatewayError('invalid_input');
  return Number(raw);
}

export async function runDemo([operation, ...args], env = process.env) {
  if (arity.get(operation) !== args.length) throw new GatewayError('invalid_input');
  if (operation === 'submit' || operation === 'reconcile') {
    const lab = new OrderLabClient(env.NETOPENX_ORDER_LAB_URL ?? '', env.NETOPENX_ORDER_LAB_TOKEN ?? '');
    return operation === 'submit'
      ? lab.submit({ reference: args[0], sku: args[1], quantity: quantity(args[2]), warehouse: args[3] })
      : lab.reconcile(args[0]);
  }
  const gateway = new GatewayClient(env.NETOPENX_GATEWAY_URL ?? '', env.NETOPENX_GATEWAY_TOKEN ?? '');
  switch (operation) {
    case 'health': return gateway.health();
    case 'catalog': return gateway.product(args[0]);
    case 'stock': return gateway.stock(...args);
    case 'price': return gateway.price(args[0], quantity(args[1]));
    case 'orders': return gateway.orders(...args);
    case 'insights': return gateway.insights(...args);
    case 'profile': return gateway.dealerProfile();
    case 'credit-preview': return gateway.creditPreview(args[0], quantity(args[1]), args[2]);
    default: throw new GatewayError('invalid_input');
  }
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  try {
    console.log(JSON.stringify(await runDemo(process.argv.slice(2))));
  } catch (error) {
    console.log(JSON.stringify({ code: error instanceof GatewayError ? error.code : 'unexpected_error' }));
    process.exitCode = 2;
  }
}
