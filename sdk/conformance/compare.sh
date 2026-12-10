#!/usr/bin/env bash
# Cross-SDK contract checks; native checks belong to each SDK.
set -euo pipefail
cd "$(dirname "$0")/../.."

python sdk/conformance/layout.py
for dir in sdk/php/examples/standalone sdk/laravel/test-app; do
    composer install --working-dir="$dir" --no-interaction --no-progress --prefer-dist
done
for test in parity panel-orders panel-finance panel-ranking admission; do
    php "sdk/conformance/php/$test.php"
done

python sdk/conformance/verify.py
python sdk/conformance/verify_order_lab.py
python sdk/conformance/gateway_e2e.py --with-go
python sdk/conformance/catalog_e2e.py --with-go
python sdk/conformance/node_panel_e2e.py
python sdk/conformance/dealer_credit_e2e.py
python sdk/conformance/order_lab_e2e.py
node --test sdk/node/tests/docker-demo.test.mjs

work="$(mktemp -d)"
trap 'rm -rf -- "$work"' EXIT
(cd sdk/go && go build -buildvcs=false -o "$work/go-gateway" ./cmd/netopenx-gateway)
python sdk/conformance/dealer_insights_e2e.py --go-cli "$work/go-gateway"
python sdk/conformance/runtime_stock_e2e.py ruby sdk/ruby/gateway.rb
cargo build --locked --manifest-path sdk/rust/Cargo.toml --target-dir "$work/rust"
python sdk/conformance/runtime_stock_e2e.py "$work/rust/debug/netopenx-kit-rust"
python sdk/conformance/demo_parity.py all
