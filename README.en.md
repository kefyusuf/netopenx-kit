# NetOpenX Kit · PHP, Laravel, Node.js, Go, Ruby and Rust

[Türkçe](README.md)

**v0.2.0-alpha.1:** Local simulated ERP only. Real authentication, field mapping and production reads/writes are not implemented. This is not an official Logo Yazılım package.

[Node.js / JavaScript / TypeScript quickstart](sdk/node/README.md) · [Node.js dealer dashboard demo](sdk/node/examples/dealer-panel/README.en.md) · [Node.js synthetic order lab](sdk/node/examples/order-lab/README.en.md)

[Plain PHP SDK](sdk/php/README.md) · [Laravel SDK](sdk/laravel/README.md)
[Ruby stock read example](sdk/ruby/README.md) · [Rust stock read example](sdk/rust/README.md) · [Demo coverage and acceptance](docs/en/demo-acceptance.md)

All runtime code, examples, test runners, and local simulators live under `sdk/`. Composer packages live separately in `sdk/php` and `sdk/laravel`; there is no root Composer package.

## Run the dashboard in Docker

From the repository root, run `docker compose up --build`, then open
`http://127.0.0.1:8780`. The demo exposes only the dashboard on loopback;
the order-writing lab and optional credit preview are off. The SDKs below
also run directly without Docker. Each has its own `examples/` and `tests/`
directories; shared wire-contract checks are in `sdk/conformance/`.

## Standalone PHP

Requires PHP 8.3+ CLI with cURL and Composer 2. Verified on PHP 8.4.28. From the extracted repository root, start the loopback fixture in one terminal:

~~~bash
php -S 127.0.0.1:8746 -t sdk/php/tests sdk/php/tests/mock-router.php
~~~

In another terminal:

~~~bash
composer install --working-dir=sdk/php/examples/standalone
php sdk/php/examples/standalone/bin/netopenx doctor
php sdk/php/examples/standalone/bin/netopenx item:show DEMO-SKU
php sdk/php/examples/standalone/bin/netopenx account:show DEMO-CARI
~~~

The doctor reports reachability, mock version and protected read separately. An item card does not represent available inventory.

## Laravel

~~~bash
composer install --working-dir=sdk/laravel/test-app
php sdk/laravel/test-app/artisan netsis:doctor
php sdk/laravel/test-app/artisan netsis:item:show DEMO-SKU
php sdk/laravel/test-app/artisan netsis:account:show DEMO-CARI
~~~

The package provider is auto-discovered. Both examples install the package from the extracted source rather than Packagist.

## Legacy PHP

After installing the standalone example, copy its bin and vendor directories together to a working directory outside the document root. Run it with a separate modern PHP CLI. Do not load its autoloader into the legacy application's process. Rebuild the standalone install from source when upgrading.

After both Composer installs, run `php sdk/php/tests/parity.php` from the repo root. The tests start their own fixture on a temporary port. The [previous order demo](sdk/laravel/examples/order-transfer/README.md) remains an independent example; it simulates duplicate prevention, a lost response and reconciliation. The [legacy PHP JSON bridge](docs/en/legacy-php-file-bridge.md) is available in the local simulation. [The real NetOpenX adapter and test-installation verification](https://github.com/kefyusuf/netopenx-kit/issues/10) are tracked separately.

[Catalog and warehouse availability guide](docs/en/catalog-and-warehouse-stock.md)

[Dealer accounts and pricing guide](docs/en/dealer-and-pricing.md)

[Order risk preview](docs/en/order-risk-preview.md)

[Simulated order admission and reconciliation](docs/en/order-admission.md)

[Standalone JSON bridge for legacy PHP](docs/en/legacy-php-file-bridge.md)

[Dealer panel](docs/en/dealer-panel.md)

[Multi-language integration: M0–M1 gateway contract](docs/en/gateway-contract.md)
