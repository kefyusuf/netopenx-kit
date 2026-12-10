# Language-neutral NetOpenX gateway: M1

[Turkish](../tr/ag-gecidi-sozlesmesi.md) · [Architecture decision](../adr/0001-language-neutral-gateway.md)

This consumer contract is separate from Logo's NetOpenX REST API.
M1 adds a loopback fixture server and client examples. Existing standalone PHP
and Laravel demo commands are unchanged.

- GET /v1/health identifies gateway readiness only, not ERP availability.
- GET /v1/catalog/items/{sku}/warehouses/{warehouse}/stock reads one
  item/warehouse within server-derived company, branch and dealer scope.
  Not found and out of scope both return 404; unverified stock returns 503.
- Known zero is a 200 with "0.000". Consumers must preserve quantities
  as fixed-three-decimal text rather than binary floating point.

Version [OpenAPI](../../contracts/v1/openapi.json) and
[the five synthetic cases](../../contracts/v1/examples.json) together.
Install sdk/conformance/requirements.txt into a Python environment, then run
python sdk/conformance/verify.py from the repository root. This checks example
data, response schemas and negative cases; it does not exercise HTTP auth,
live inventory or the Netsis service.

## Run the local demo

From the repository root, start the loopback fixture in one terminal:

~~~bash
php -S 127.0.0.1:8747 -t sdk/php/services/gateway/public sdk/php/services/gateway/router.php
~~~

In another terminal (Bash/WSL):

~~~bash
export NETOPENX_GATEWAY_URL=http://127.0.0.1:8747
export NETOPENX_GATEWAY_TOKEN=demo-a
composer install -d sdk/php/examples/standalone
composer install -d sdk/laravel/test-app
php sdk/php/examples/standalone/bin/gateway stock DEMO-SKU W1
php sdk/laravel/test-app/artisan netsis:gateway stock DEMO-SKU W1
node sdk/node/examples/node-js/gateway.mjs stock DEMO-SKU W1
node sdk/node/examples/node-ts/gateway.mts stock DEMO-SKU W1
~~~

All four return "0.000" as JSON text. Node 24+ examples share the same local
package. Choose warehouse EXACT for a precision case or OFFLINE for source
unavailability. The demo-b actor cannot read this resource. These are public
fictional credentials; bind to loopback only. The fixture never calls Netsis.

After setup, run python sdk/conformance/gateway_e2e.py to check HTTP and all
four clients with the golden cases. The runner selects its own temporary port.

## Go client

The [independent Go module and CLI](../../sdk/go/README.md) share the same
gateway and environment variables. On Go 1.25+, run
`go run ./cmd/netopenx-gateway stock DEMO-SKU W1` from `sdk/go`.
The amount stays a string in Go as well.

Run `python sdk/conformance/gateway_e2e.py --with-go` from the repository
root to include Go in the shared tests, and `go test ./...` from `sdk/go`
for the Go-specific checks.

## Product card and dealer unit price

With the local gateway running, reuse the same environment variables:

~~~bash
php sdk/php/examples/standalone/bin/gateway product DEMO-SKU
php sdk/php/examples/standalone/bin/gateway price DEMO-SKU 10
php sdk/laravel/test-app/artisan netsis:gateway product DEMO-SKU
php sdk/laravel/test-app/artisan netsis:gateway price DEMO-SKU 10
~~~

Product cards include name, barcode, unit, active flag and attributes.
A barcode is text and keeps leading zeros; inventory is read separately.

Quotes accept whole quantities from 1 through 1,000,000. Dealer A pays
TRY 1,200 per unit at 9 and TRY 1,100 at 10; dealer B pays TRY 1,350 at 10.
These are synthetic, tax-exclusive unit prices. Minor-unit amounts stay
as text. A missing effective price or a hidden product returns 404; an
unverifiable source returns 503. A quote does not authorize an order.

Standalone PHP, Laravel, Node.js and Go support both operations.
The [Node.js quickstart](../../sdk/node/README.md) uses one package for JS
and TS. Check all five consumers with
`python sdk/conformance/catalog_e2e.py --with-go`.

## Dealer order reads

`GET /v1/dealer/orders/{from}/{to}/{approval}` returns order summaries
only for the authenticated demo dealer. ISO calendar dates (YYYY-MM-DD)
are inclusive; the portal filter is `all`, `pending`, `approved`, or
`rejected`. ERP approval and fulfillment are independent fields. An empty
result is `200 {"orders":[]}`; an unverified read is not an empty result.

Node.js: `await client.orders('2026-12-01', '2026-12-10', 'pending')`.
[Dashboard example with both order lists](../../sdk/node/examples/dealer-panel/README.en.md).

## Dealer finance and product ranking

`GET /v1/dealer/insights/{from}/{to}/{currency}` reads a scoped statement,
future-due open documents as of the period end, and the top five products.
TRY and USD are queried separately. Products rank by net invoiced base
quantity after returns, using SKU order for ties. Minor-unit amounts and
thousandth-unit quantities are exact decimal strings. Node.js usage:
`client.insights('2026-12-01', '2026-12-10', 'TRY')`.

## Dealer profile and advisory credit preview

`GET /v1/dealer/profile` and `GET /v1/dealer/credit-preview/{sku}/{quantity}/{warehouse}`
use the optional local risk fixture for the server-selected demo dealer.
`write_authorized` is always `false`; evidence amounts are minor-unit strings.
Indeterminate is not permission. [Setup and test](../../sdk/node/examples/dealer-panel/README.en.md).
