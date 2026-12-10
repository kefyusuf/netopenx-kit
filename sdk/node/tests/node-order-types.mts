import { OrderLabClient, type SyntheticOrder } from '@kefyusuf/netopenx-gateway/order-lab';

const client = new OrderLabClient('http://127.0.0.1:8748', 'demo-a');
const order: SyntheticOrder = { reference: 'DEMO', sku: 'DEMO-SKU', quantity: 1, warehouse: 'W1' };
const result = await client.submit(order);
if (result.status === 'accepted') {
  const document: string = result.document;
  void document;
}
const reconciled = await client.reconcile(order.reference);
if (reconciled.status === 'no_local_record') {
  // @ts-expect-error An unrecorded reference has no simulated document.
  void reconciled.document;
}
// @ts-expect-error Dealer scope cannot be sent as order data.
await client.submit({ ...order, dealer: 'demo-b' });
