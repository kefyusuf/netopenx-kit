# NetOpenX gateway client for Go

This is an independent Go module with no external dependencies. It reads the
synthetic gateway over loopback. No direct Netsis access or order writes are
implemented. The Go module follows the repository path; no public release
is implied.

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

[English gateway contract](../../docs/en/gateway-contract.md) ·
[Türkçe ağ geçidi sözleşmesi](../../docs/tr/ag-gecidi-sozlesmesi.md)
