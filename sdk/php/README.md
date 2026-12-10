# Düz PHP SDK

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
komutunu çalıştır. [Eski PHP dosya köprüsü](../../docs/tr/eski-php-dosya-koprusu.md)
ana projenin Composer yükleyicisini veya PHP sürümünü değiştirmez.

## English

The plain PHP package contains the framework-independent client and demo
primitives. The standalone Composer consumer does not install Laravel.
The commands above run the local fixture only; no real ERP is configured.
[Laravel adapter](../laravel/README.md) · [Coverage](../../docs/en/demo-acceptance.md).
