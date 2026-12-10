# NetOpenX Kit for Node.js

One ESM package for JavaScript and TypeScript. From Node.js 24+, read product
cards, warehouse stock and dealer-scoped prices from the local demo gateway.
The package uses Node's standard library and ships TypeScript declarations.
It is private and is not published to npm. It is not a browser SDK.

## Local installation

Start the loopback fixture from the repository root:

~~~sh
php -S 127.0.0.1:8747 -t services/gateway/public services/gateway/router.php
~~~

Then, from your own Node project, install the package by local path:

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
