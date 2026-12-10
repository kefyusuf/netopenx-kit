#!/usr/bin/env bash
# Optional real-container smoke test; run with a local Docker Engine and free port 8780.
set -euo pipefail
cd "$(dirname "$0")/../../.."
project="netopenx-kit-smoke-$$"
scratch="$(mktemp -d)"
docker compose --project-name "$project" config --quiet
trap 'docker compose --project-name "$project" down --remove-orphans; rm -rf -- "$scratch"' EXIT
docker compose --project-name "$project" up --build --wait --wait-timeout 60
curl --fail --silent --show-error http://127.0.0.1:8780/ >"$scratch/panel.html"
grep -F 'B2B-A-002' "$scratch/panel.html" >/dev/null
grep -F '1.100,00 TL' "$scratch/panel.html" >/dev/null
test "$(curl --silent -o /dev/null -w '%{http_code}' --request POST http://127.0.0.1:8780/v1/simulation/orders)" = 404
printf '%s\n' 'PASS Docker dashboard, prices and pending order; no write endpoint'
