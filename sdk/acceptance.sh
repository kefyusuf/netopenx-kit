#!/usr/bin/env bash
# Optional clean-source aggregate for developers with every runtime installed.
set -euo pipefail
cd "$(dirname "$0")/.."
for sdk in php laravel node go ruby rust; do
    bash "sdk/$sdk/tests/run.sh"
done
bash sdk/conformance/compare.sh
