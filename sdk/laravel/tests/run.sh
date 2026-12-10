#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."

for dir in test-app examples/order-transfer; do
    composer install --working-dir="$dir" --no-interaction --no-progress --prefer-dist
done
php tests/provider.php
composer test --working-dir=examples/order-transfer
