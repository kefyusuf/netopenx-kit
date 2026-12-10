import { GatewayClient, runGatewayCommand } from '../../sdk/node/index.js';

const client = new GatewayClient('http://127.0.0.1:8747', 'demo-a');
const stock = await client.stock('DEMO-SKU', 'W1');
const exact: string = stock.available_quantity;
void exact;
// @ts-expect-error Quantities must not be exposed as numbers.
const numeric: number = stock.available_quantity;
void numeric;
// @ts-expect-error Warehouse is required.
await client.stock('DEMO-SKU');
const result = await runGatewayCommand(['stock', 'DEMO-SKU', 'W1'], 'http://127.0.0.1:8747');
if (result[0] === 2) {
  const reason: string = result[1].code;
  void reason;
}
