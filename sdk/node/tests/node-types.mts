import { GatewayClient, runGatewayCommand } from '@kefyusuf/netopenx-gateway';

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

const product = await client.product('DEMO-SKU');
const barcode: string | null = product.barcode;
void barcode;
const quote = await client.price(product.sku, 10);
const priceText: string = quote.unit_price_minor;
void priceText;
// @ts-expect-error Amounts in minor units are strings.
const priceNumber: number = quote.unit_price_minor;
void priceNumber;
// @ts-expect-error A quote uses a numeric whole-item count.
await client.price(product.sku, '10');

const orderList = await client.orders('2026-12-01', '2026-12-10', 'pending');
const portal: 'pending' | 'approved' | 'rejected' | undefined = orderList.orders[0]?.portal_approval;
void portal;
// @ts-expect-error The filter is for portal approval only.
await client.orders('2026-12-01', '2026-12-10', 'not_submitted');

const insights = await client.insights('2026-12-01', '2026-12-10', 'TRY');
const closing: string = insights.closing_minor;
void closing;
// @ts-expect-error The demo does not support currency conversion.
await client.insights('2026-12-01', '2026-12-10', 'EUR');

const profile = await client.dealerProfile();
const account: string = profile.account_code;
void account;
const preview = await client.creditPreview('DEMO-SKU', 3, 'W1');
const advisoryOnly: false = preview.write_authorized;
void advisoryOnly;
// @ts-expect-error Advisory decisions cannot authorize writes.
const writeFlag: true = preview.write_authorized;
void writeFlag;
