# NetOpenX Kit for Node.js

[Browser-based dealer dashboard demo](examples/dealer-panel/README.en.md)

One ESM package for JavaScript and TypeScript. From Node.js 24+, read product
cards, warehouse stock and dealer-scoped prices from the local demo gateway.
The package uses Node's standard library and ships TypeScript declarations.
It is private and is not published to npm. It is not a browser SDK.

[Türkçe](README.tr.md)

## Run the examples from a fresh checkout

Use Node.js 24+. From the repository root, start the shared fixture in Docker
without host PHP, or use the [native instructions](../../docs/en/local-fixtures.md):

~~~sh
docker compose -f compose.fixtures.yaml up --build -d --wait
~~~

In another terminal, from the same directory:

~~~sh
export NETOPENX_GATEWAY_URL=http://127.0.0.1:8747
export NETOPENX_GATEWAY_TOKEN=demo-a
node sdk/node/examples/node-js/gateway.mjs product DEMO-SKU
node sdk/node/examples/node-js/gateway.mjs stock DEMO-SKU W1
node sdk/node/examples/node-ts/gateway.mts price DEMO-SKU 10
~~~

For PowerShell, set the same variables with
`$env:NETOPENX_GATEWAY_URL = 'http://127.0.0.1:8747'` and
`$env:NETOPENX_GATEWAY_TOKEN = 'demo-a'`, then run the same three Node
commands. Neither Composer nor npm installation is needed for these examples.
Expect barcode `0123456789012`, W1 stock `0.000`, and a unit price of
`110000` kuruş (1,100.00 TRY, excluding VAT) for ten units. A known zero stock
is a valid result; these are read-only examples with fictional data.

## Install into your own Node project

With the demo still running, install the package by local path from your own Node project:

~~~sh
npm install /path/to/netopenx-kit/sdk/node
~~~

Use the same import in JavaScript or TypeScript:

~~~js
import { GatewayClient } from '@kefyusuf/netopenx-gateway';

const gateway = new GatewayClient('http://127.0.0.1:8747', 'demo-a');
const product = await gateway.product('DEMO-SKU');
const stock = await gateway.stock(product.sku, 'W1');
const quote = await gateway.price(product.sku, 10);

console.log(product.barcode, stock.available_quantity, quote.unit_price_minor);
~~~

The result is `0123456789012 0.000 110000`. Keep quantities and minor-unit
prices as text if exactness matters. A quote does not authorize a purchase.
The bearer value is a fictional demo identity; the package does not accept
a non-loopback URL. [Setup and tests](../../docs/en/gateway-contract.md) ·
[Türkçe](../../docs/tr/ag-gecidi-sozlesmesi.md)

Synthetic write and reconciliation are opt-in and live under the separate [Node.js order lab](examples/order-lab/README.en.md) entry point. The default SDK still reads only.

## Full synthetic demo

Start the [shared local fixture](../../docs/en/local-fixtures.md) and set the read environment.
JavaScript and TypeScript use the same SDK:

~~~sh
node sdk/node/examples/node-js/demo.mjs profile
node sdk/node/examples/node-ts/demo.mts insights 2026-12-01 2026-12-10 TRY
~~~

To try order submission and reconciliation, follow the guide’s `--order-lab` step.
