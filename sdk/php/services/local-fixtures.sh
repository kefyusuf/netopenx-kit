#!/usr/bin/env bash
set -e

usage() {
    cat <<'HELP'
Usage: bash sdk/php/services/local-fixtures.sh [--order-lab]

Start the synthetic mock (127.0.0.1:8746) and read-only gateway (127.0.0.1:8747).
--order-lab also starts the synthetic write lab (127.0.0.1:8748) with fresh
SQLite state that is deleted on shutdown. Use PARITY-LOST to simulate a lost
response. No ERP connection is used.

Requires PHP CLI 8.4+ with cURL and PDO SQLite. Override ports with
NETOPENX_MOCK_PORT, NETOPENX_GATEWAY_PORT, and NETOPENX_ORDER_LAB_PORT.
HELP
}

fail() {
    printf 'Local fixtures: %s\n' "$*" >&2
    exit 1
}

order_lab=false
case "$#:${1-}" in
    0:) ;;
    1:--order-lab) order_lab=true ;;
    1:-h|1:--help) usage; exit 0 ;;
    *) usage >&2; exit 2 ;;
esac

mock_port=${NETOPENX_MOCK_PORT-8746}
gateway_port=${NETOPENX_GATEWAY_PORT-8747}
lab_port=${NETOPENX_ORDER_LAB_PORT-8748}
check_port() {
    local port=$2
    [[ $port =~ ^[1-9][0-9]{0,4}$ ]] && ((port <= 65535)) || fail "$1 must be a port from 1 to 65535."
}
check_port NETOPENX_MOCK_PORT "$mock_port"
check_port NETOPENX_GATEWAY_PORT "$gateway_port"
[[ $mock_port != "$gateway_port" ]] || fail 'Mock and gateway ports must differ.'
if $order_lab; then
    check_port NETOPENX_ORDER_LAB_PORT "$lab_port"
    [[ $lab_port != "$mock_port" && $lab_port != "$gateway_port" ]] || fail 'Order lab port must differ from the mock and gateway ports.'
fi

command -v php >/dev/null || fail 'Install PHP CLI 8.4+ with cURL and PDO SQLite.'
php -r 'exit(PHP_SAPI === "cli" && PHP_VERSION_ID >= 80400
    && extension_loaded("curl") && extension_loaded("pdo_sqlite") ? 0 : 1);' \
    || fail 'PHP CLI 8.4+ with cURL and PDO SQLite is required.'

services="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd -P)"
tmp_root="$(cd "${TMPDIR:-/tmp}" && pwd -P)" || fail 'Temporary directory is unavailable.'
umask 077
work="$(mktemp -d "$tmp_root/netopenx-fixtures.XXXXXXXX")" || fail 'Could not create a temporary directory.'
pids=()
cleanup() {
    for pid in "${pids[@]}"; do kill "$pid" 2>/dev/null || true; done
    for pid in "${pids[@]}"; do wait "$pid" 2>/dev/null || true; done
    rm -rf -- "$work"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
# Run one PHP process per listener so shutdown owns every server it starts.
unset PHP_CLI_SERVER_WORKERS

start_server() {
    local name=$1 port=$2 docroot=$3 router=$4 log pid attempt
    shift 4
    log="$work/$name.log"
    : > "$log"
    env "$@" php -S "127.0.0.1:$port" -t "$docroot" "$router" >> "$log" 2>&1 &
    pid=$!
    pids+=("$pid")
    for ((attempt=0; attempt<100; attempt++)); do
        if ! kill -0 "$pid" 2>/dev/null; then break; fi
        # The owned process must confirm its bind, even if a previous run serves the same route.
        if grep -qF "Development Server (http://127.0.0.1:$port) started" "$log"; then return; fi
        sleep 0.05
    done
    cat "$log" >&2
    fail "Could not start $name on 127.0.0.1:$port."
}

fixture_url="http://127.0.0.1:$mock_port"
gateway_url="http://127.0.0.1:$gateway_port"
mkdir "$work/public"
db= lost=
if $order_lab; then
    mkdir "$work/order-lab"
    db="$work/erp.sqlite"
    lost=PARITY-LOST
fi
start_server mock "$mock_port" "$work/public" "$services/../tests/mock-router.php" \
    "NETOPENX_MOCK_ORDER_DB=$db" "NETOPENX_MOCK_TEST_LOST_REFERENCE=$lost"
start_server gateway "$gateway_port" "$services/gateway/public" "$services/gateway/router.php" \
    "NETOPENX_PREVIEW_FIXTURE_URL=$fixture_url"

# Profile readiness validates the gateway-to-mock connection without touching write state.
php -r '
    $handle = curl_init($argv[1]."/v1/dealer/profile");
    curl_setopt_array($handle, [
        CURLOPT_HTTPHEADER => ["Authorization: Bearer demo-a"],
        CURLOPT_PROXY => "",
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT_MS => 500,
        CURLOPT_TIMEOUT_MS => 2000,
    ]);
    $body = curl_exec($handle);
    $data = is_string($body) ? json_decode($body, true) : null;
    exit(curl_getinfo($handle, CURLINFO_RESPONSE_CODE) === 200 && ($data["account_code"] ?? null) === "CARI-A" ? 0 : 1);
' -- "$gateway_url" || fail 'The gateway could not read the mock dealer profile.'

if $order_lab; then
    start_server order-lab "$lab_port" "$services/order-lab/public" "$services/order-lab/router.php" \
        NETOPENX_ORDER_LAB_ENABLED=1 "NETOPENX_ORDER_LAB_FIXTURE_URL=$fixture_url" \
        "NETOPENX_ORDER_LAB_STATE_DIR=$work/order-lab"
fi

printf 'Mock: %s\nRead-only gateway: %s\n' "$fixture_url" "$gateway_url"
if $order_lab; then
    printf 'Order lab: http://127.0.0.1:%s (temporary state; lost-response reference PARITY-LOST)\n' "$lab_port"
else
    printf 'Order lab: disabled (pass --order-lab to enable)\n'
fi
printf 'Ready. Press Ctrl+C to stop.\n'

while :; do
    for pid in "${pids[@]}"; do
        kill -0 "$pid" 2>/dev/null || fail "A fixture server exited (PID $pid)."
    done
    sleep 1
done
