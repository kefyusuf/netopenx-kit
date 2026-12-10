# Synthetic demo scenarios and acceptance

[Türkçe](../tr/demo-kabul.md)

PHP, Laravel, JavaScript, TypeScript, Go, Ruby and Rust run the same
scenarios through their own client code. They share the data, HTTP contract
and expected outcome, while API style, types and error handling stay
language-specific. The Docker dealer dashboard is a separate, read-only
Node.js example.

## Try one SDK

Run the example from the repository root. The shared fixture requires
Python 3.12 and PHP 8.4 CLI (cURL, PDO SQLite and mbstring). Use Node.js 24+,
Go 1.25+, Ruby 3.3 or Rust 1.96 as applicable. On Windows use Bash/WSL for
the full acceptance suite. Before running the PHP or Laravel examples,
install the corresponding dependencies:

~~~sh
composer install --working-dir=sdk/php/examples/standalone
composer install --working-dir=sdk/laravel/test-app
~~~

~~~sh
python sdk/conformance/demo_parity.py node-js --show-results
~~~

Replace `node-js` with `php`, `laravel`, `node-ts`, `go`, `ruby` or
`rust`. Each run starts and cleans up three loopback fixture services and
disposable SQLite state; it needs no ERP credentials. The read and order
services use separate fixtures, so the confirmed-zero read does not define
the order simulator’s initial inventory.

## What every SDK verifies

- Product card, warehouse stock (exact decimal and confirmed zero), and two price tiers
- Dealer orders, pending portal approval, account movements, open future-due documents and top products
- Dealer profile and isolation, and a credit preview that grants no write access
- No document for a denied order; acceptance, exact replay, conflicting replay and read-only lost-response reconciliation

The respective SDK’s `tests/` directory contains deeper runtime-specific tests.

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
