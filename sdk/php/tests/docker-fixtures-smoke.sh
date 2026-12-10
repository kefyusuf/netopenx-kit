#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/../../.."

[[ -f compose.fixtures.yaml ]] || { echo 'Missing the independent SDK fixture Compose file.' >&2; exit 1; }
docker compose version
project="netopenx-sdk-smoke-$$"
compose=(docker compose -p "$project" -f compose.fixtures.yaml)
cleanup() {
    local status=$?
    if (( status != 0 )); then "${compose[@]}" --profile orders logs >&2 || true; fi
    "${compose[@]}" --profile orders down --remove-orphans >/dev/null
}
trap cleanup EXIT

request() {
    curl --noproxy '*' --silent --show-error --fail --max-time 10 -H 'Authorization: Bearer demo-a' "$@"
}
gateway=http://127.0.0.1:8747
lab=http://127.0.0.1:8748/v1/simulation/orders
published() {
    local id
    id=$("${compose[@]}" --profile orders ps -q "$1")
    docker inspect --format '{{json .HostConfig.PortBindings}}' "$id"
}
submit() {
    request -H 'Content-Type: application/json' --data '{"reference":"PARITY-LOST","sku":"DEMO-SKU","quantity":1,"warehouse":"W1"}' "$lab"
}
"${compose[@]}" up --build --wait --wait-timeout 60
[[ $(published fixtures | jq -c 'to_entries | map(.value[])') == '[{"HostIp":"127.0.0.1","HostPort":"8747"}]' ]]
[[ -z $("${compose[@]}" --profile orders ps -q order-lab) ]]
request "$gateway/v1/dealer/profile" | jq -e '.account_code == "CARI-A"' >/dev/null
request "$gateway/v1/dealer/credit-preview/DEMO-SKU/3/W1" | jq -e '.status == "eligible" and .write_authorized == false' >/dev/null
[[ $(curl --noproxy '*' -sS -o /dev/null -w '%{http_code}' --max-time 10 --data '{}' "$gateway/v1/simulation/orders") == 405 ]]
NETOPENX_GATEWAY_URL="$gateway" NETOPENX_GATEWAY_TOKEN=demo-a node sdk/node/examples/node-js/demo.mjs profile | jq -e '.account_code == "CARI-A"' >/dev/null

"${compose[@]}" --profile orders up --build --wait --wait-timeout 60
[[ $(published order-lab | jq -c 'to_entries | map(.value[])') == '[{"HostIp":"127.0.0.1","HostPort":"8748"}]' ]]
submit | jq -e '.status == "unknown"' >/dev/null
document=$(request "$lab/PARITY-LOST" | jq -er 'select(.status == "accepted") | .document')
[[ $document == SIM-* ]]
[[ $(submit | jq -er '.document') == "$document" ]]

"${compose[@]}" --profile orders stop order-lab
"${compose[@]}" --profile orders up --wait --wait-timeout 60 order-lab
request "$lab/PARITY-LOST" | jq -e '.status == "no_local_record"' >/dev/null

echo 'PASS Docker SDK fixtures: read-only defaults, Node.js client, opt-in orders, reconciliation, and state reset'
