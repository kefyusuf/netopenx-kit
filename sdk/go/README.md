# NetOpenX gateway client for Go

This is an independent Go module with no external dependencies. It reads the
synthetic gateway over loopback. No direct Netsis access or order writes are
implemented. The Go module follows the repository path; no public release
is implied.

From the repository root, start the fixture:

~~~sh
php -S 127.0.0.1:8747 -t services/gateway/public services/gateway/router.php
~~~

In another terminal with Go 1.25 or later:

~~~sh
cd sdk/go
export NETOPENX_GATEWAY_URL=http://127.0.0.1:8747
export NETOPENX_GATEWAY_TOKEN=demo-a
go run ./cmd/netopenx-gateway stock DEMO-SKU W1
go run ./cmd/netopenx-gateway product DEMO-SKU
go run ./cmd/netopenx-gateway price DEMO-SKU 10
go test ./...
~~~

On Windows PowerShell, set the same values with `$env:NETOPENX_GATEWAY_URL`
and `$env:NETOPENX_GATEWAY_TOKEN`. Use the example binary directly when
checking exit codes: go run reports a wrapped status for failures.

Stock quantities are strings. A known zero, a hidden resource and an
unavailable source are distinct. The demo bearer IDs are fictional and local.
See the [shared fixture and test instructions](../../docs/en/gateway-contract.md).
