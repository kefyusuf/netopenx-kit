#!/usr/bin/env bash
set -euo pipefail

launcher="$(cd "$(dirname "${BASH_SOURCE[0]}")/../services" && pwd -P)/local-fixtures.sh"
work="$(mktemp -d)"
launcher_pid=
cleanup() {
    if [[ -n $launcher_pid ]]; then
        kill "$launcher_pid" 2>/dev/null || true
        wait "$launcher_pid" 2>/dev/null || true
    fi
    rm -rf -- "$work"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

fail() {
    printf '%s\n' "$*" >&2
    if [[ -f $work/launcher.log ]]; then cat "$work/launcher.log" >&2; fi
    exit 1
}

# Keep all three ephemeral sockets open until distinct ports have been selected.
read -r NETOPENX_MOCK_PORT NETOPENX_GATEWAY_PORT NETOPENX_ORDER_LAB_PORT < <(php -r '
    for ($i = 0; $i < 3; $i++) {
        $sockets[] = $socket = stream_socket_server("tcp://127.0.0.1:0");
        $ports[] = explode(":", stream_socket_get_name($socket, false))[1];
    }
    echo implode(" ", $ports), PHP_EOL;
')
export NETOPENX_MOCK_PORT NETOPENX_GATEWAY_PORT NETOPENX_ORDER_LAB_PORT
export TMPDIR="$work"
export PHP_CLI_SERVER_WORKERS=2
# Ambient write configuration must have no effect on either launcher mode.
export NETOPENX_MOCK_ORDER_DB="$work/inherited.sqlite" NETOPENX_MOCK_TEST_LOST_REFERENCE=SMOKE-FIRST
export NETOPENX_ORDER_LAB_ENABLED=1 NETOPENX_ORDER_LAB_STATE_DIR="$work"

mock="http://127.0.0.1:$NETOPENX_MOCK_PORT"
gateway="http://127.0.0.1:$NETOPENX_GATEWAY_PORT"
lab="http://127.0.0.1:$NETOPENX_ORDER_LAB_PORT"

request() {
    php -r '
        [$expected, $url, $token] = array_slice($argv, 1, 3);
        $handle = curl_init($url);
        $headers = ["Authorization: Bearer ".$token];
        if (isset($argv[4])) {
            $headers[] = "Content-Type: application/json";
            curl_setopt($handle, CURLOPT_POSTFIELDS, $argv[4]);
        }
        curl_setopt_array($handle, [
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_PROXY => "",
            CURLOPT_CONNECTTIMEOUT_MS => 500,
            CURLOPT_TIMEOUT_MS => 3500,
        ]);
        $body = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        if ($status !== (int) $expected) {
            fwrite(STDERR, "$url: expected HTTP $expected, got $status ".($body ?: curl_error($handle)).PHP_EOL);
            exit(1);
        }
        echo $body;
    ' -- "$@"
}

field() {
    php -r '
        $body = json_decode(stream_get_contents(STDIN), true, 16, JSON_THROW_ON_ERROR);
        echo json_encode($body[$argv[1]], JSON_THROW_ON_ERROR);
    ' -- "$1"
}

expect_closed() {
    php -r 'exit(@stream_socket_client("tcp://127.0.0.1:".$argv[1], $errno, $errstr, 0.2) === false ? 0 : 1);' -- "$1"
}

start() {
    : > "$work/launcher.log"
    bash "$launcher" "$@" >> "$work/launcher.log" 2>&1 &
    launcher_pid=$!
    for ((i=0; i<100; i++)); do
        if grep -qF 'Ready.' "$work/launcher.log"; then return; fi
        kill -0 "$launcher_pid" 2>/dev/null || fail 'Fixture launcher exited before readiness.'
        sleep 0.05
    done
    fail 'Fixture launcher did not become ready.'
}

stop() {
    kill "$launcher_pid"
    local status=0
    wait "$launcher_pid" || status=$?
    launcher_pid=
    [[ $status == 143 ]] || fail "Launcher exited with $status after TERM."
    for port in "$NETOPENX_MOCK_PORT" "$NETOPENX_GATEWAY_PORT" "$NETOPENX_ORDER_LAB_PORT"; do
        expect_closed "$port" || fail "Listener survived shutdown on $port."
    done
    if compgen -G "$work/netopenx-fixtures.*" > /dev/null; then
        fail 'Launcher temporary state survived shutdown.'
    fi
    [[ ! -e $work/inherited.sqlite && ! -e $work/attempts.sqlite ]] || fail 'Launcher wrote to inherited storage.'
}

start
[[ $(request 200 "$mock/api/v2/public/Ping" demo-a | field mock) == true ]] || fail 'Mock ping failed.'
[[ $(request 200 "$gateway/v1/dealer/profile" demo-a | field account_code) == '"CARI-A"' ]] || fail 'Dealer profile failed.'
preview=$(request 200 "$gateway/v1/dealer/credit-preview/DEMO-SKU/3/W1" demo-a)
[[ $(field status <<< "$preview") == '"eligible"' && $(field write_authorized <<< "$preview") == false ]] || fail 'Read-only credit preview failed.'
[[ $(request 405 "$gateway/v1/simulation/orders" demo-a '{}' | field code) == '"method_not_allowed"' ]] || fail 'Gateway accepted a write.'
[[ $(request 503 "$mock/demo/admission/capability" fixture-dealer-a | field status) == '"mock_writes_disabled"' ]] || fail 'Mock writes were enabled by default.'
expect_closed "$NETOPENX_ORDER_LAB_PORT" || fail 'Order lab listened by default.'
stop

start --order-lab
submit() {
    request 200 "$lab/v1/simulation/orders" demo-a "{\"reference\":\"$1\",\"sku\":\"DEMO-SKU\",\"quantity\":1,\"warehouse\":\"W1\"}"
}
normal=$(submit SMOKE-FIRST)
[[ $(field status <<< "$normal") == '"accepted"' && $(field document <<< "$normal") == '"SIM-'* ]] || fail 'Opt-in order was not accepted.'
[[ $(submit SMOKE-FIRST) == "$normal" ]] || fail 'Replay differed from the first result.'
[[ $(submit PARITY-LOST | field status) == '"unknown"' ]] || fail 'Lost-response scenario did not become unknown.'
recovered=$(request 200 "$lab/v1/simulation/orders/PARITY-LOST" demo-a)
[[ $(field status <<< "$recovered") == '"accepted"' && $(field document <<< "$recovered") != "$(field document <<< "$normal")" ]] || fail 'Lost-response reconciliation failed.'
stop

start --order-lab
[[ $(request 200 "$lab/v1/simulation/orders/SMOKE-FIRST" demo-a | field status) == '"no_local_record"' ]] || fail 'Previous run left order state.'
fresh=$(submit SMOKE-FIRST)
[[ $(field status <<< "$fresh") == '"accepted"' && $(field document <<< "$fresh") != "$(field document <<< "$normal")" ]] || fail 'Previous run left ERP state.'
stop
printf 'PASS local fixtures: read-only by default, opt-in writes, replay, reconciliation, reset and shutdown\n'
