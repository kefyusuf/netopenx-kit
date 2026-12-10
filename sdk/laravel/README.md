# Laravel SDK

[English](#english)

`kefyusuf/netopenx-laravel`, [PHP SDK](../php/README.md) üzerinde çalışan
ayrı Composer paketi ve Artisan adaptörüdür. Paketler yayımlanmadı;
örnek uygulama ikisini de bu repodan kurar.

## Ortak sentetik demo

Güncel örnek `sdk/laravel/test-app` içindedir. Repo kökünden bağımlılıkları
kur. İlk terminalde [ortak fixture’ı](../../docs/tr/yerel-fixture.md)
başlat; PHP 8.4+ CLI, cURL ve PDO SQLite gerekir.

~~~sh
composer install --working-dir=sdk/laravel/test-app
bash sdk/php/services/local-fixtures.sh
~~~

İkinci terminalde, repo kökünden:

~~~sh
export NETOPENX_GATEWAY_URL=http://127.0.0.1:8747 NETOPENX_GATEWAY_TOKEN=demo-a
php sdk/laravel/test-app/artisan netsis:demo catalog DEMO-SKU
php sdk/laravel/test-app/artisan netsis:demo insights 2026-12-01 2026-12-10 TRY
~~~

Sipariş simülasyonu için fixture’ı `--order-lab` ile yeniden başlat ve
ayrı sipariş değişkenlerini ayarla:

~~~sh
export NETOPENX_ORDER_LAB_URL=http://127.0.0.1:8748 NETOPENX_ORDER_LAB_TOKEN=demo-a
php sdk/laravel/test-app/artisan netsis:demo submit LARAVEL-DEMO-001 DEMO-SKU 1 W1
php sdk/laravel/test-app/artisan netsis:demo reconcile LARAVEL-DEMO-001
~~~

## Test ve tarihsel örnek

SDK’nın kendi testleri için `bash sdk/laravel/tests/run.sh` çalıştır.
[Test uygulaması](test-app/) güncel sağlayıcıyı ve Artisan komutlarını kullanır.

[Tarihsel v0.1 sipariş demosu](examples/order-transfer/README.md) ayrı bir
Laravel uygulamasıdır. Oradaki `netsis:demo` bir sipariş dosyası alır;
yukarıdaki `netsis:demo` ise önce bir işlem adı alır. Komutları birbirinin
yerine kullanma.

## English

The separate `kefyusuf/netopenx-laravel` package adds Artisan commands to
the PHP SDK. Use the current example in `sdk/laravel/test-app`, following
the commands above and the [shared fixture guide](../../docs/en/local-fixtures.md).
The write lab is an explicit opt-in and uses a separate endpoint.

Run `bash sdk/laravel/tests/run.sh` for the SDK’s tests. The
[historical v0.1 example](examples/order-transfer/README.md) is a different
Laravel application: its `netsis:demo` takes an order file, while the
current SDK’s command takes an operation name.
