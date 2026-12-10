#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."

ruby -c gateway.rb
ruby tests/gateway_test.rb
