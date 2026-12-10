#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."

npm test
tsc --noEmit --strict --module nodenext --target es2022 tests/node-types.mts tests/node-order-types.mts

work="$(mktemp -d)"
trap 'rm -rf -- "$work"' EXIT
mkdir "$work/consumer"
npm --cache="$work/cache" pack . --pack-destination "$work" --silent
cp tests/node-types.mts tests/node-order-types.mts "$work/consumer/"

cd "$work/consumer"
printf '%s\n' '{"private":true,"type":"module"}' > package.json
npm --cache="$work/cache" install --no-audit --offline --ignore-scripts "$work"/*.tgz
tsc --noEmit --strict --module nodenext --target es2022 node-types.mts node-order-types.mts
node --input-type=module -e 'import {GatewayClient} from "@kefyusuf/netopenx-gateway"; import {OrderLabClient} from "@kefyusuf/netopenx-gateway/order-lab"; if (!GatewayClient || !OrderLabClient) process.exit(1)'
