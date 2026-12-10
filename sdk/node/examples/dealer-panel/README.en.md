# Node.js dealer dashboard demo

[Türkçe](README.md) · [Node.js SDK quickstart](../../README.md)

See warehouse stock, the **unit price** at two quantities for the same
product, and read-only dealer orders. The page uses no frontend framework or browser JavaScript. A
Node.js server renders HTML from the local fixture via the shared SDK.

## Docker quickstart

From the repository root, run `docker compose up --build` and open
`http://127.0.0.1:8780`. Use Docker Engine 28+ and the Compose plugin.
PHP and Node.js run inside the container; no SDK runtime is needed on the
host. Only the read-only panel is published to loopback. The credit preview
and order-writing lab stay disabled. Stop with `docker compose down`.

Optional real-container smoke test, when port 8780 is free:
`bash sdk/node/tests/docker-smoke.sh`. See
[Docker loopback port publishing](https://docs.docker.com/engine/network/port-publishing/).

## Run

Requires Node.js 24+ and PHP 8.3+ CLI. No npm or Composer installation is
needed. Open two terminals at the repository root. The same commands work
in PowerShell and Bash.

Terminal 1:

~~~sh
php -S 127.0.0.1:8747 -t sdk/php/services/gateway/public sdk/php/services/gateway/router.php
~~~

Terminal 2:

~~~sh
node sdk/node/examples/dealer-panel/server.mjs
~~~

Open **http://127.0.0.1:8780** in a browser. Both servers listen on
loopback. To avoid a conflicting panel port, set `NETOPENX_PANEL_PORT`.
If the fixture uses a different port, point `NETOPENX_GATEWAY_URL` to
`http://127.0.0.1:<port>`. Use Ctrl+C in both terminals to stop.

## Expected output

- DEMO-SKU, barcode 0123456789012, and **0.000** stock at warehouse W1.
- 9 units: **1,200.00 TRY** per unit; 10 units: **1,100.00 TRY** per unit.
  Both exclude VAT. A quote does not reserve stock or approve an order.
- In the December 1–10, 2026 demo period the dealer lists **B2B-A-002**
  and **B2B-A-001**. Only B2B-A-002 is pending portal approval. Portal
  approval, ERP approval, and fulfillment have separate columns.
- If orders cannot be verified, the panel returns 503 instead of showing
  an empty list, while preserving verified catalog data. The server uses a
  fixed demo dealer; the URL cannot switch it.

This demo does not connect to Netsis, authenticate real dealers, write
orders, or check live credit. Historical orders are independent of the write
demo. [PHP/Laravel dealer panel and finance guide](../../../../docs/en/dealer-panel.md)

HTTP test (Python 3, no additional Python dependencies):

~~~sh
python sdk/conformance/node_panel_e2e.py
~~~

## Finance and product summaries

The TRY statement closes at 9,500.00 TRY. The 6,000.00 TRY future-due open
total is calculated separately and excludes documents due on the cutoff.
DEMO-SKU ranks first at 9.500 units after returns. If insights cannot be
verified, the page preserves valid orders and catalog data. Additional
test: `python sdk/conformance/dealer_insights_e2e.py`.

## Optional dealer profile and credit preview

Requires the PHP cURL extension. In a third terminal, run
`php -S 127.0.0.1:8746 sdk/php/tests/mock-router.php` at the repository root.
Leave `NETOPENX_MOCK_ORDER_DB` unset so the write simulator stays disabled.

Before restarting the gateway, set this variable in its terminal:

- PowerShell: `$env:NETOPENX_PREVIEW_FIXTURE_URL = 'http://127.0.0.1:8746'`
- Bash: `export NETOPENX_PREVIEW_FIXTURE_URL=http://127.0.0.1:8746`

Open the dealer profile and credit preview link. Three units cost 4,320.00 TRY
against 6,000.00 TRY available credit; five cost 7,200.00 TRY and are refused.
This preview uses separate synthetic stock from the catalog page. Even
an eligible result never authorizes a write. With the optional service disabled,
the catalog works while the preview page reports that its source is unavailable.

HTTP test: `python sdk/conformance/dealer_credit_e2e.py`.
