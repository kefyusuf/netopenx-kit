import { GatewayError } from '../../sdk/node/index.js';
import { OrderLabClient } from '../../sdk/node/order-lab.js';

try {
  const [operation, ...args] = process.argv.slice(2);
  const client = new OrderLabClient(process.env.NETOPENX_ORDER_LAB_URL, process.env.NETOPENX_ORDER_LAB_TOKEN);
  let result;
  if (operation === 'submit' && args.length === 4) {
    const [reference, sku, rawQuantity, warehouse] = args;
    const quantity = Number(rawQuantity);
    if (String(quantity) !== rawQuantity) throw new GatewayError('invalid_input');
    result = await client.submit({ reference, sku, quantity, warehouse });
  } else if (operation === 'reconcile' && args.length === 1) {
    result = await client.reconcile(args[0]);
  } else {
    throw new GatewayError('invalid_input');
  }
  console.log(JSON.stringify(result));
} catch (error) {
  if (!(error instanceof GatewayError)) throw error;
  console.log(JSON.stringify({ code: error.code }));
  process.exitCode = 2;
}
