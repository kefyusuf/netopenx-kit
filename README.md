# NetOpenX Kit · PHP, Laravel, Node.js, Go, Ruby ve Rust

[English](README.en.md)

**v0.2.0-alpha.1:** Bu sürüm yalnızca yerel sahte ERP ile çalışır. Gerçek Netsis kimlik doğrulaması, alan eşleşmesi ve canlı okuma/yazma bu sürümde yoktur. Paket Logo Yazılım tarafından yayımlanmamıştır.

[Node.js / JavaScript / TypeScript hızlı başlangıç](sdk/node/README.tr.md) · [Türkçe köprü rehberi](docs/tr/ag-gecidi-sozlesmesi.md) · [Node.js bayi paneli demosu](sdk/node/examples/dealer-panel/README.md) · [Node.js sentetik sipariş ve mutabakat](sdk/node/examples/order-lab/README.md)

[Düz PHP SDK](sdk/php/README.md) · [Laravel SDK](sdk/laravel/README.md)
[Ruby stok okuma örneği](sdk/ruby/README.md) · [Rust stok okuma örneği](sdk/rust/README.md) · [Demo kapsamı ve kabul testleri](docs/tr/demo-kabul.md)

## Bayi panelini Docker ile aç

Repo kökünde `docker compose up --build` çalıştırıp tarayıcıdan
`http://127.0.0.1:8780` adresini aç. Yalnızca panel yerel adrese açılır;
sipariş yazma simülatörü ve isteğe bağlı limit ön kontrolü kapalıdır.
Aşağıdaki SDK’lar Docker olmadan da çalışır. Her SDK’nın `examples/`
ve `tests/` klasörü ayrıdır; ortak API doğrulaması `sdk/conformance/` altındadır.

## 1. Laravel’siz çalıştır

PHP 8.3+ CLI, cURL uzantısı ve Composer 2 gerekir. Bu sürüm PHP 8.4.28 üzerinde test edildi. ZIP’i açıp proje kökünde iki terminal kullanın.

Terminal 1:

~~~bash
php -S 127.0.0.1:8746 -t sdk/php/tests sdk/php/tests/mock-router.php
~~~

Terminal 2:

~~~bash
composer install --working-dir=sdk/php/examples/standalone
php sdk/php/examples/standalone/bin/netopenx doctor
php sdk/php/examples/standalone/bin/netopenx item:show DEMO-SKU
php sdk/php/examples/standalone/bin/netopenx account:show DEMO-CARI
~~~

İlk komut bağlantı, sahte sürüm ve korumalı okuma sonucunu ayrı gösterir. İkinci komut `DEMO-SKU` stok kartını döndürür. Stok kartı depo miktarı değildir.

## 2. Aynı çekirdeği Laravel’de çalıştır

~~~bash
composer install --working-dir=sdk/laravel/test-app
php sdk/laravel/test-app/artisan netsis:doctor
php sdk/laravel/test-app/artisan netsis:item:show DEMO-SKU
php sdk/laravel/test-app/artisan netsis:account:show DEMO-CARI
~~~

Laravel test uygulaması `sdk/laravel` içindeki adaptörü ve `sdk/php` içindeki çekirdeği yerel Composer yollarından yükler. Kök dizinde Composer paketi yoktur. Daha önce kökten kurduysanız PHP için `sdk/php`, Laravel entegrasyonu için ayrıca `sdk/laravel` yolunu kullanın.

## 3. Eski projeden ayrı klasör

Bağımsız örneği kurduktan sonra örneğin `bin/` ve `vendor/` klasörlerini birlikte, web kökü dışında bir çalışma dizinine kopyalayın. Sonra o dizinden modern PHP CLI ile çalıştırın. Eski uygulamanın PHP sürümünü veya Composer yükleyicisini değiştirmeyin. Güncelleme için paketin yeni ZIP’inden bağımsız kurulumu yeniden hazırlayın. Bu alfada sadece yerel sahte servise istek gönderilebilir.

## Doğrulama ve sipariş örneği

İki Composer kurulumu tamamlandıktan sonra proje kökünden `php sdk/php/tests/parity.php` çalıştırın. Test kendi sahte HTTP sunucusunu ayrı portta başlatır. Normal kullanım için başlattığınız sunucuyu önceden kapatmanız gerekmez.

[Önceki sipariş aktarımı demosu](sdk/laravel/examples/order-transfer/README.md) ayrı bir örnektir; sahte ERP’de çift sipariş ve kaydedilip yanıtı kaybolan sipariş senaryolarını gösterir. [Eski PHP için JSON köprüsü](docs/tr/eski-php-dosya-koprusu.md) yerel simülasyonda kullanılabilir. [Gerçek Netsis adaptörü ve test firması doğrulaması](https://github.com/kefyusuf/netopenx-kit/issues/10) ayrı takip ediliyor. [Mimari tasarım](docs/tr/mimari-tasarim.md)

[Katalog ve depo bazlı stok rehberi](docs/tr/katalog-ve-depo-stogu.md)

[Bayi hesabı ve fiyat rehberi](docs/tr/bayi-ve-fiyat.md)

[Sipariş ön kontrolü](docs/tr/siparis-on-kontrolu.md)

[Sahte ERP sipariş kabulü ve mutabakat](docs/tr/siparis-kabul-ve-mutabakat.md)

[Eski PHP için bağımsız JSON köprüsü](docs/tr/eski-php-dosya-koprusu.md)

[Bayi paneli](docs/tr/bayi-paneli.md)

[Çok dilli entegrasyon: M0–M1 köprü sözleşmesi](docs/tr/ag-gecidi-sozlesmesi.md)
