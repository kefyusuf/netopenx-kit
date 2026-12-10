# PHP SDK

[English](#english)

`kefyusuf/netopenx-php` framework bağımsızdır. İstemci ve ortak demo iş
kuralları `src/` içinde; sahte HTTP servisleri `services/` içinde. Laravel
servis sağlayıcısı bu paketin parçası değildir.

Repo kökünden bağımsız örneği kur:

~~~sh
composer install --working-dir=sdk/php/examples/standalone
php -S 127.0.0.1:8746 -t sdk/php/tests sdk/php/tests/mock-router.php
~~~

İkinci terminalde `php sdk/php/examples/standalone/bin/netopenx doctor`
komutunu çalıştır.

## Ortak sentetik demo

Composer kurulumundan sonra repoda `python sdk/conformance/demo_parity.py php --show-results`
komutunu çalıştır. [Kabul senaryosu](../../docs/tr/demo-kabul.md) yerel
servisleri ve geçici SQLite dosyalarını kendisi başlatır. Aşağıdaki
komutları tek tek denemek için [ağ geçidini](../../docs/en/gateway-contract.md)
(profil ve limit için `NETOPENX_PREVIEW_FIXTURE_URL` ile) ve
[sipariş laboratuvarını](../node/examples/order-lab/README.md) başlat:

~~~sh
export NETOPENX_GATEWAY_URL=http://127.0.0.1:8747 NETOPENX_GATEWAY_TOKEN=demo-a
export NETOPENX_ORDER_LAB_URL=http://127.0.0.1:8748 NETOPENX_ORDER_LAB_TOKEN=demo-a
php sdk/php/examples/standalone/bin/gateway health
php sdk/php/examples/standalone/bin/gateway catalog DEMO-SKU
php sdk/php/examples/standalone/bin/gateway stock DEMO-SKU EXACT
php sdk/php/examples/standalone/bin/gateway price DEMO-SKU 10
php sdk/php/examples/standalone/bin/gateway orders 2026-12-01 2026-12-10 pending
php sdk/php/examples/standalone/bin/gateway insights 2026-12-01 2026-12-10 TRY
php sdk/php/examples/standalone/bin/gateway profile
php sdk/php/examples/standalone/bin/gateway credit-preview DEMO-SKU 3 W1
php sdk/php/examples/standalone/bin/gateway submit PHP-DEMO-001 DEMO-SKU 1 W1
php sdk/php/examples/standalone/bin/gateway reconcile PHP-DEMO-001
~~~

Komutlar sözleşmedeki JSON’u döndürür; fiyat ve stok hassasiyetini
korumak için ondalık değerler metindir. Yazma yalnızca ayrı simülatörde
yapılır. `unknown` sonucunda isteği tekrarlamadan aynı referansla
mutabakat sorgula. Ön kontrol, sipariş yazma yetkisi vermez.

## English

The plain PHP package contains the framework-independent client and demo
primitives. The standalone Composer consumer does not install Laravel.
The commands above run the local fixture only; no real ERP is configured.
Try the full PHP example with
`python sdk/conformance/demo_parity.py php --show-results` after Composer
install. It starts the read-only gateway, the separate synthetic order lab
and disposable SQLite state. Start those fixtures manually to use the
individual CLI examples above. Read failures return a JSON error; an
uncertain submission returns `unknown` and should be reconciled without
resending. Run `php sdk/php/tests/fixture-consumer.php` for focused
transport and response validation checks.

[Laravel adapter](../laravel/README.md) · [Coverage](../../docs/en/demo-acceptance.md)
