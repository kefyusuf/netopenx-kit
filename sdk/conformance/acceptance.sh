#!/usr/bin/env bash
# Full synthetic acceptance. Needs the local development runtimes in docs/tr/demo-kabul.md.
set -euo pipefail
cd "$(dirname "$0")/../.."

for exe in php composer node npm tsc python go ruby cargo rustfmt; do
    command -v "$exe" >/dev/null || { printf 'Missing required tool: %s\n' "$exe" >&2; exit 1; }
done
php -r 'exit(extension_loaded("curl") && extension_loaded("pdo_sqlite") ? 0 : 1);'
python -c 'import jsonschema'
python sdk/conformance/layout.py
work="$(mktemp -d)"
trap 'rm -rf -- "$work"' EXIT

for dir in sdk/php/examples/standalone sdk/laravel/test-app sdk/laravel/examples/order-transfer; do
    composer install --working-dir="$dir" --no-interaction --no-progress --prefer-dist
done
php sdk/php/tests/fixture-consumer.php
bash sdk/php/tests/local-fixtures-smoke.sh
php sdk/laravel/tests/provider.php
for test in sdk parity panel-orders panel-finance panel-ranking admission; do
    php "sdk/php/tests/$test.php"
done
composer test --working-dir=sdk/laravel/examples/order-transfer

python sdk/conformance/verify.py
python sdk/conformance/verify_order_lab.py
python sdk/conformance/gateway_e2e.py --with-go
python sdk/conformance/catalog_e2e.py --with-go
python sdk/conformance/node_panel_e2e.py
python sdk/conformance/dealer_credit_e2e.py
python sdk/conformance/order_lab_e2e.py

(cd sdk/go && go test -count=1 ./... && go vet ./... && go build -buildvcs=false -o "$work/go-gateway" ./cmd/netopenx-gateway)
python sdk/conformance/dealer_insights_e2e.py --go-cli "$work/go-gateway"

npm --prefix sdk/node test
node --test sdk/node/tests/docker-demo.test.mjs
tsc --noEmit --strict --module nodenext --target es2022 sdk/conformance/node-types.mts sdk/conformance/node-order-types.mts
mkdir "$work/npm-consumer"
root="$PWD"
npm --cache="$work/npm-cache" pack ./sdk/node --pack-destination "$work" --silent
(
    cd "$work/npm-consumer"
    printf '%s\n' '{"private":true,"type":"module"}' > package.json
    npm --cache="$work/npm-cache" install --no-audit --offline --ignore-scripts "$work"/*.tgz
    sed 's#../../sdk/node/order-lab.js#@kefyusuf/netopenx-gateway/order-lab#' "$root/sdk/conformance/node-order-types.mts" > consumer.mts
    tsc --noEmit --strict --module nodenext --target es2022 consumer.mts
    node --input-type=module -e 'import {GatewayClient} from "@kefyusuf/netopenx-gateway"; import {OrderLabClient} from "@kefyusuf/netopenx-gateway/order-lab"; if (!GatewayClient || !OrderLabClient) process.exit(1)'
)

ruby -c sdk/ruby/gateway.rb
ruby sdk/ruby/tests/gateway_test.rb
python sdk/conformance/runtime_stock_e2e.py ruby sdk/ruby/gateway.rb
cargo fmt --manifest-path sdk/rust/Cargo.toml --check
cargo test --locked --manifest-path sdk/rust/Cargo.toml --target-dir "$work/rust"
cargo build --locked --manifest-path sdk/rust/Cargo.toml --target-dir "$work/rust"
python sdk/conformance/runtime_stock_e2e.py "$work/rust/debug/netopenx-kit-rust"

python sdk/conformance/demo_parity.py all

printf '%s\n' 'PASS: full synthetic demo acceptance'
