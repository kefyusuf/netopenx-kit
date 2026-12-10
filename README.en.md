# NetOpenX PHP · standalone PHP + Laravel

[Türkçe](README.md)

**v0.2.0-alpha.1:** Local simulated ERP only. Real authentication, field mapping and production reads/writes are not implemented. This is not an official Logo Yazılım package.

## Standalone PHP

Requires PHP 8.3+ CLI with cURL and Composer 2. Verified on PHP 8.4.28. From the extracted repository root, start the loopback fixture in one terminal:

~~~bash
php -S 127.0.0.1:8746 -t tests tests/mock-router.php
~~~

In another terminal:

~~~bash
composer install --working-dir=examples/standalone
php examples/standalone/bin/netopenx doctor
php examples/standalone/bin/netopenx item:show DEMO-SKU
php examples/standalone/bin/netopenx account:show DEMO-CARI
~~~

The doctor reports reachability, mock version and protected read separately. An item card does not represent available inventory.

## Laravel

~~~bash
composer install --working-dir=tests/laravel
php tests/laravel/artisan netsis:doctor
php tests/laravel/artisan netsis:item:show DEMO-SKU
php tests/laravel/artisan netsis:account:show DEMO-CARI
~~~

The package provider is auto-discovered. Both examples install the package from the extracted source rather than Packagist.

## Legacy PHP

After installing the standalone example, copy its bin and vendor directories together to a working directory outside the document root. Run it with a separate modern PHP CLI. Do not load its autoloader into the legacy application's process. Rebuild the standalone install from source when upgrading.

After both Composer installs, run `php tests/parity.php` from the repo root. The tests start their own fixture on a temporary port. The [previous order demo](examples/order-transfer/README.md) remains an independent example; it simulates duplicate prevention, a lost response and reconciliation. A legacy JSON queue and a real NetOpenX adapter are future work.

[Catalog and warehouse availability guide](docs/en/catalog-and-warehouse-stock.md)

[Dealer accounts and pricing guide](docs/en/dealer-and-pricing.md)

[Order risk preview](docs/en/order-risk-preview.md)

[Simulated order admission and reconciliation](docs/en/order-admission.md)

[Standalone JSON bridge for legacy PHP](docs/en/legacy-php-file-bridge.md)

[Dealer panel](docs/en/dealer-panel.md)
