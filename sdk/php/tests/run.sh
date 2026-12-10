#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."

composer install --working-dir=examples/standalone --no-interaction --no-progress --prefer-dist
php tests/sdk.php
php tests/fixture-consumer.php
bash tests/local-fixtures-smoke.sh
