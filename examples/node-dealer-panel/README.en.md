# Node.js dealer dashboard demo

[Türkçe](README.md) · [Node.js SDK quickstart](../../sdk/node/README.md)

See warehouse stock and the **unit price** at two quantities for the same
product. The page uses no frontend framework or browser JavaScript. A
Node.js server renders HTML from the local fixture via the shared SDK.

## Run

Requires Node.js 24+ and PHP 8.3+ CLI. No npm or Composer installation is
needed. Open two terminals at the repository root. The same commands work
in PowerShell and Bash.

Terminal 1:

~~~sh
php -S 127.0.0.1:8747 -t services/gateway/public services/gateway/router.php
~~~

Terminal 2:

~~~sh
node examples/node-dealer-panel/server.mjs
~~~

Open **http://127.0.0.1:8780** in a browser. Both servers listen on
loopback. To avoid a conflicting panel port, set `NETOPENX_PANEL_PORT`.
If the fixture uses a different port, point `NETOPENX_GATEWAY_URL` to
`http://127.0.0.1:<port>`. Use Ctrl+C in both terminals to stop.

## Expected output

- DEMO-SKU, barcode 0123456789012, and **0.000** stock at warehouse W1.
- 9 units: **1,200.00 TRY** per unit; 10 units: **1,100.00 TRY** per unit.
  Both exclude VAT. A quote does not reserve stock or approve an order.
- If the fixture is stopped, the page returns 503 without showing
  unverified prices or stock. The server uses a fixed demo dealer; the
  URL cannot switch it.

This demo does not connect to Netsis, authenticate real dealers, write
orders, or check credit. For order and finance examples, see the
[dealer panel guide in Turkish](../../docs/tr/bayi-paneli.md).

HTTP test (Python 3, no additional Python dependencies):

~~~sh
python tests/contract/node_panel_e2e.py
~~~
