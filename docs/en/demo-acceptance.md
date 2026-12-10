# Synthetic demo: coverage and acceptance

[Türkçe](../tr/demo-kabul.md)

Coverage below refers to runnable **synthetic** examples. It does not mean
live NetOpenX support or identical feature coverage in every runtime.

| Runtime | Health / stock | Card / price | Five dealer reads | Profile and credit preview | Submit / reconcile |
|---|---|---|---|---|---|
| [Standalone PHP](../../sdk/php/examples/standalone) | Gateway | Gateway | PHP CLI | PHP CLI | SQLite simulator |
| [Laravel](../../sdk/laravel/test-app) | Gateway | Gateway | Artisan | Artisan | SQLite simulator |
| [Node.js: JavaScript and TypeScript](../../sdk/node/README.md) | Gateway | Gateway | SDK + [dashboard](../../sdk/node/examples/dealer-panel/README.en.md) | SDK + separate risk demo in dashboard | [Separate order lab](../../sdk/node/examples/order-lab/README.en.md) |
| [Go](../../sdk/go/README.md) | Gateway | Gateway | SDK + example CLI | — | — |
| [Ruby](../../sdk/ruby/README.md) | Gateway | — | — | — | — |
| [Rust](../../sdk/rust/README.md) | Gateway | — | — | — | — |

Dealer reads include orders, orders pending portal approval, account
movements, future-due open documents, and top products by net invoiced
quantity. PHP/Laravel also demonstrate order detail. The legacy PHP
[file bridge](legacy-php-file-bridge.md) sends versioned JSON to a separate
worker without installing the package in the old application.

## What is shared?

Each SDK owns its `examples/` and `tests/`. Language-specific interfaces,
types, errors, provider wiring and test idioms stay with each SDK.
`sdk/conformance/` checks only shared HTTP outcomes across supported
capabilities: for example, confirmed zero stock is "0.000"; an unavailable
source is an error, not zero. Unsupported capabilities are not run as if
the SDK implemented them. Docker is optional; native setup remains supported.

## Clean-source acceptance

Use Bash or WSL. Install PHP 8.4 with cURL and PDO SQLite, Composer 2, Node.js
24+ and npm, TypeScript 5.9 on PATH, Go 1.25+, Ruby 3.3, Rust 1.96 with
Cargo and rustfmt, and Python 3.

~~~sh
python -m pip install -r sdk/conformance/requirements.txt
bash sdk/conformance/acceptance.sh
~~~

The gate builds or installs dependencies with the standard tools and sends
requests only to local synthetic services. It exercises shared contracts,
dealer isolation, explicit failures, JavaScript and TypeScript package
consumption, duplicate and uncertain submissions, and reconciliation without
a second ERP document. Browser rendering, performance, and production
compatibility are outside the automated gate.

[Separate test-company verification (#10)](https://github.com/kefyusuf/netopenx-kit/issues/10)
is required for live ERP claims. Publishing and production deployment are
separate decisions.
