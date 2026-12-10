# NetOpenX gateway client for Go

This is an independent Go module with no external dependencies. It reads the
synthetic gateway over loopback. No direct Netsis access or order writes are
available against a real ERP. A separate explicitly configured order lab
simulates order writes locally. The Go module follows the repository path;
no public release is implied.

From the repository root, start the fixture:

~~~sh
php -S 127.0.0.1:8747 -t sdk/php/services/gateway/public sdk/php/services/gateway/router.php
~~~

In another terminal with Go 1.25 or later:

~~~sh
cd sdk/go
export NETOPENX_GATEWAY_URL=http://127.0.0.1:8747
export NETOPENX_GATEWAY_TOKEN=demo-a
go run ./cmd/netopenx-gateway stock DEMO-SKU W1
go run ./cmd/netopenx-gateway product DEMO-SKU
go run ./cmd/netopenx-gateway price DEMO-SKU 10
go run ./examples/stock
~~~

On Windows PowerShell, set the same values with `$env:NETOPENX_GATEWAY_URL`
and `$env:NETOPENX_GATEWAY_TOKEN`. Use the example binary directly when
checking exit codes: go run reports a wrapped status for failures.

The direct SDK example in [examples/stock](examples/stock/main.go) prints
`9007199254740993.001 ADET`. Run `go test ./...` from `sdk/go` for the
[Go tests](tests/), which start their own loopback servers.

Stock quantities are strings. A known zero, a hidden resource and an
unavailable source are distinct. The demo bearer IDs are fictional and local.
See the [shared fixture and test instructions](../../docs/en/gateway-contract.md).

## Dealer dashboard reads

Use the same local fixture and synthetic token as for the catalog:

~~~sh
go run ./cmd/netopenx-gateway orders 2026-12-01 2026-12-10 pending
go run ./cmd/netopenx-gateway insights 2026-12-01 2026-12-10 TRY
~~~

The date bounds are inclusive. Orders can be filtered by portal approval;
ERP approval and fulfillment remain independent. Insights combine a statement,
future-due open documents as of the end date, and the top five products by
net invoiced quantity. TRY and USD are queried separately. Preserve minor-unit
amounts and thousandth-unit quantities as strings.

## Unified synthetic example

From the repository root, start the mock source in one terminal. PHP needs
cURL for profile/preview and PDO SQLite for the optional write lab.

~~~sh
mkdir -p .local-order-lab
export NETOPENX_MOCK_ORDER_DB="$PWD/.local-order-lab/erp.sqlite"
export NETOPENX_MOCK_TEST_LOST_REFERENCE=GO-LOST
php -S 127.0.0.1:8746 sdk/php/tests/mock-router.php
~~~

In a second terminal from the repository root, start the read gateway with
the optional profile/preview source:

~~~sh
export NETOPENX_PREVIEW_FIXTURE_URL=http://127.0.0.1:8746
php -S 127.0.0.1:8747 -t sdk/php/services/gateway/public sdk/php/services/gateway/router.php
~~~

In a third terminal run the Go example. Every successful command prints
one JSON object in the shared HTTP contract shape.

~~~sh
cd sdk/go
export NETOPENX_GATEWAY_URL=http://127.0.0.1:8747 NETOPENX_GATEWAY_TOKEN=demo-a
go run ./examples/synthetic health
go run ./examples/synthetic catalog DEMO-SKU
go run ./examples/synthetic stock DEMO-SKU EXACT
go run ./examples/synthetic price DEMO-SKU 10
go run ./examples/synthetic orders 2026-12-01 2026-12-10 pending
go run ./examples/synthetic insights 2026-12-01 2026-12-10 TRY
go run ./examples/synthetic profile
go run ./examples/synthetic credit-preview DEMO-SKU 1 W1
~~~

Price is dealer-scoped and takes no warehouse. Credit preview includes a
warehouse, but never authorizes a write or reserves anything.

To exercise simulated submission and reconciliation, start a separate lab
listener from the repository root, using the same disposable data directory:

~~~sh
export NETOPENX_ORDER_LAB_ENABLED=1
export NETOPENX_ORDER_LAB_FIXTURE_URL=http://127.0.0.1:8746
export NETOPENX_ORDER_LAB_STATE_DIR="$PWD/.local-order-lab"
php -S 127.0.0.1:8748 -t sdk/php/services/order-lab/public sdk/php/services/order-lab/router.php
~~~

Back in the terminal in `sdk/go`:

~~~sh
export NETOPENX_ORDER_LAB_URL=http://127.0.0.1:8748 NETOPENX_ORDER_LAB_TOKEN=demo-a
go run ./examples/synthetic submit GO-OK DEMO-SKU 1 W1
go run ./examples/synthetic submit GO-LOST DEMO-SKU 1 W1
go run ./examples/synthetic reconcile GO-LOST
~~~

The order lab is loopback-only and uses only its explicit lab configuration.
It never uses gateway credentials as a fallback. Inspect the JSON `status`:
success at the HTTP layer does not mean an order was accepted. If submission
returns `unknown`, reconcile under the same dealer and reference without
submitting again. Use fresh references or fresh disposable state to rerun
the lost-response demonstration.

[English gateway contract](../../docs/en/gateway-contract.md) ·
[Türkçe ağ geçidi sözleşmesi](../../docs/tr/ag-gecidi-sozlesmesi.md)
