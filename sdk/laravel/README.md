# Laravel SDK

[English](#english)

`kefyusuf/netopenx-laravel` ayrı bir Composer paketidir. Servis sağlayıcısı,
config ve Artisan komutları buradadır. Ortak iş kurallarını bağımlılık
olarak aldığı [düz PHP SDK](../php/README.md) çalıştırır.

İlk terminalde PHP sahte servisini çalıştır:

~~~sh
php -S 127.0.0.1:8746 -t sdk/php/tests sdk/php/tests/mock-router.php
~~~

İkinci terminalde:

~~~sh
composer install --working-dir=sdk/laravel/test-app
php sdk/laravel/test-app/artisan netsis:doctor
~~~

Bu Composer örneği iki paketi yerel klasörden yükler ve servis sağlayıcısını
otomatik keşfeder. Composer kurulumundan sonra yerel Laravel entegrasyon
testi için, PHP sahte servisini çalıştırmadan:

~~~sh
php sdk/laravel/tests/provider.php
~~~

[Ayrı Laravel sipariş aktarımı demosu](examples/order-transfer/README.md).

## Ortak sentetik demo

Composer kurulumundan sonra repoda
`python sdk/conformance/demo_parity.py laravel --show-results` komutunu
çalıştır. Fixture servisleri ve SQLite dosyaları geçicidir.

Elle denemek için [PHP örneğindeki](../php/README.md#ortak-sentetik-demo)
servisleri başlat ve aynı ortam değişkenlerini kullan. Artisan aynı
komutları kabul eder:

~~~sh
php sdk/laravel/test-app/artisan netsis:demo catalog DEMO-SKU
php sdk/laravel/test-app/artisan netsis:demo insights 2026-12-01 2026-12-10 TRY
php sdk/laravel/test-app/artisan netsis:demo submit LARAVEL-DEMO-001 DEMO-SKU 1 W1
php sdk/laravel/test-app/artisan netsis:demo reconcile LARAVEL-DEMO-001
~~~

Bu Artisan örneği ayrı sipariş laboratuvarına HTTP üzerinden bağlanır;
yerel JSON kuyruğuna veya gerçek Netsis’e erişmez.

## English

The Laravel service provider and Artisan integration ship in the separate
`kefyusuf/netopenx-laravel` package. It uses the plain PHP SDK through a
Composer dependency; neither package is published. Run the fixture and
test application above for a clean local installation.

After Composer installs the test app, `php sdk/laravel/tests/provider.php` tests
provider discovery, container binding and Artisan behavior without a mock server.
Use `python sdk/conformance/demo_parity.py laravel --show-results` for the
full synthetic scenario. The provider's `netsis:demo` command accepts the
same operations as the standalone PHP example and prints the contract JSON.
