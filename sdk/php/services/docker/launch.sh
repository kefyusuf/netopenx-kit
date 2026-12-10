#!/usr/bin/env bash
set -euo pipefail

case "$#:${1-}" in
    0:) edge=8757; upstream=8747 ;;
    1:--order-lab) edge=8758; upstream=8748 ;;
    *) printf 'Usage: launch.sh [--order-lab]\n' >&2; exit 2 ;;
esac

pids=()
cleanup() {
    if (( ${#pids[@]} )); then
        kill "${pids[@]}" 2>/dev/null || true
        wait "${pids[@]}" 2>/dev/null || true
    fi
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

# Keep fixture listeners local to the container. The TCP bridge preserves Host.
NETOPENX_MOCK_PORT=8746 NETOPENX_GATEWAY_PORT=8747 NETOPENX_ORDER_LAB_PORT=8748 \
    bash services/local-fixtures.sh "$@" &
pids+=("$!")
socat "TCP4-LISTEN:$edge,bind=0.0.0.0,reuseaddr,fork" "TCP4:127.0.0.1:$upstream" &
pids+=("$!")
wait -n "${pids[@]}"
