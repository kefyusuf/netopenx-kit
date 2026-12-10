# Dil bağımsız NetOpenX köprüsü: M1

[İngilizce](../en/gateway-contract.md) · [Mimari karar](../adr/0001-language-neutral-gateway.md)

Bu taslak Logo Netsis REST API'si değil, bizim istemcilerimizin kullanacağı
köprü API'sidir. M1 yerel sentetik sunucu ve istemci örnekleri ekler. Mevcut PHP ve
Laravel demosu aynı komutlarla çalışmaya devam eder.

- GET /v1/health: Köprünün kendi sağlığı. ERP'nin erişilebilirliğini göstermez.
- GET /v1/catalog/items/{sku}/warehouses/{warehouse}/stock: Bayi kapsamında
  tek ürün ve tek depo için stok. Firma/şube/bayi, sunucunun doğruladığı
  kimlikten gelir. İstemci bu alanları seçemez. Erişilemeyen ve bulunamayan
  kayıt aynı 404 yanıtını alır; stok doğrulanamazsa 503 gelir.
- Doğrulanmış sıfır stok 200 ve "0.000" döner. Miktar üç basamaklı ondalık
  metindir; SDK'lar sonucu float'a çevirmeden korumalıdır.

[OpenAPI sözleşmesi](../../contracts/v1/openapi.json) ve
[beş sentetik örnek](../../contracts/v1/examples.json) birlikte sürümlenir.
Python ortamında sdk/conformance/requirements.txt bağımlılıklarını kurup
proje kökünde python sdk/conformance/verify.py çalıştırın. Bu kontrol örnekleri
ve olumsuz şema vakalarını doğrular. HTTP yetkilendirme, gerçek zamanlı stok
ve Netsis uyumluluğu test edilmiş sayılmaz.

## Yerel çalıştırma

PHP CLI ve cURL ile, proje kökünde ilk terminalde:

~~~bash
php -S 127.0.0.1:8747 -t sdk/php/services/gateway/public sdk/php/services/gateway/router.php
~~~

İkinci terminalde Bash/WSL kullanıcıları için (PowerShell'de aynı değişkenleri
`$env:NETOPENX_GATEWAY_URL` ve `$env:NETOPENX_GATEWAY_TOKEN` ile ayarlayın):

~~~bash
export NETOPENX_GATEWAY_URL=http://127.0.0.1:8747
export NETOPENX_GATEWAY_TOKEN=demo-a
composer install -d sdk/php/examples/standalone
composer install -d sdk/laravel/test-app
php sdk/php/examples/standalone/bin/gateway stock DEMO-SKU W1
php sdk/laravel/test-app/artisan netsis:gateway stock DEMO-SKU W1
node sdk/node/examples/node-js/gateway.mjs stock DEMO-SKU W1
node sdk/node/examples/node-ts/gateway.mts stock DEMO-SKU W1
~~~

Dört örnek de aynı `0.000` değerini JSON metni olarak döndürür. Node 24+
kullanın; JavaScript ve TypeScript aynı yerel paketi içe aktarır. `EXACT`
deposu hassasiyet sınamasıdır; `OFFLINE` veri kaynağı kesintisini gösterir.
`demo-b` aynı kaydı göremez. Bu kimlikler herkesçe bilinen sentetik demo
değerleridir. Sunucuyu yalnız loopback'e bağlayın. Netsis'e bağlantı yoktur.

Kurulumdan sonra `python sdk/conformance/gateway_e2e.py` HTTP'yi ve dört
istemciyi aynı örneklerle sınar. Test kendi geçici portunu seçer.

## Go istemcisi

[Go modülü ve örnek CLI](../../sdk/go/README.md) PHP veya Node paketlerinin
içine eklenmedi. Go 1.25+ ile `sdk/go` klasöründe
`go run ./cmd/netopenx-gateway stock DEMO-SKU W1` çalıştırın. Aynı yerel
sunucu ve ortam değişkenleri geçerlidir. Miktar Go tarafında da metindir.

Ortak HTTP sınamasına Go'yu eklemek için proje kökünde
`python sdk/conformance/gateway_e2e.py --with-go` çalıştırın. Go modülünün
altında `go test ./...` istemcinin kendi testlerini çalıştırır.

## Ürün kartı ve bayiye özel fiyat

Yerel köprü çalışırken, aynı ortam değişkenleriyle:

~~~bash
php sdk/php/examples/standalone/bin/gateway product DEMO-SKU
php sdk/php/examples/standalone/bin/gateway price DEMO-SKU 10
php sdk/laravel/test-app/artisan netsis:gateway product DEMO-SKU
php sdk/laravel/test-app/artisan netsis:gateway price DEMO-SKU 10
~~~

Ürün kartı ad, barkod, birim, aktiflik ve özellikleri döndürür. Barkod metin
olarak taşınır; baştaki sıfır kaybolmaz. Stok ayrı uçtadır.

Fiyat okuması şimdilik 1–1.000.000 arası tam adet alır. Örnekte bayi A için
9 adette birim fiyat 1.200 TL, 10 adette 1.100 TL; bayi B için 10 adette
1.350 TL. Bunlar sentetik ve KDV hariç birim fiyatlardır. Kuruş tutarı JSON'da
metindir. Geçerli fiyat yoksa/ürün kapsam dışındaysa 404, fiyat kaynağı
doğrulanamıyorsa 503 döner. Fiyat sonucu sipariş izni değildir.

Bu okumalar düz PHP, Laravel, Node.js ve Go istemcilerinde desteklenir.
[Node.js hızlı başlangıcı](../../sdk/node/README.md) JavaScript ve TypeScript
için aynı npm paketini kullanır. Beş örneği birlikte test etmek için:
`python sdk/conformance/catalog_e2e.py --with-go`.

## Bayi siparişlerini okuma

`GET /v1/dealer/orders/{from}/{to}/{approval}` yalnızca doğrulanmış demo
bayisinin sipariş özetlerini döndürür. ISO takvim tarihleri (YYYY-MM-DD)
dahildir; `approval` portal filtresidir: `all`, `pending`, `approved` veya
`rejected`. ERP onayı ve teslimat ayrı alanlardır. Geçerli boş liste
`200 {"orders":[]}` döner; doğrulanamayan okuma boş listeye çevrilmez.

Node.js: `await client.orders('2026-12-01', '2026-12-10', 'pending')`.
[İki sipariş listesinin panel örneği](../../sdk/node/examples/dealer-panel/README.md).

## Cari özet ve ürün sıralaması

`GET /v1/dealer/insights/{from}/{to}/{currency}` seçilen tarih aralığında
cari hareketleri, dönem sonu itibarıyla vadesi gelmemiş açık evrakı ve en
çok satın alınan beş ürünü birlikte okur. TRY ve USD ayrı sorgulanır.
Ürün sıralaması ciroya göre değil, iade düşülmüş faturalanan miktara göre
yapılır; eşitlikte ürün kodu sırası kullanılır. API, en küçük para birimi
(`_minor`) ve binde bir miktar (`_milli`) değerlerini metin olarak döndürür.
Node.js karşılığı: `client.insights('2026-12-01', '2026-12-10', 'TRY')`.

## Bayi profili ve danışma amaçlı limit ön kontrolü

`GET /v1/dealer/profile` ve `GET /v1/dealer/credit-preview/{sku}/{quantity}/{warehouse}`
sunucuda seçilen sahte bayi için ayrı yerel risk simülatörünü okur.
`write_authorized` her durumda `false`; tutarlar kuruş cinsinden metindir.
Belirsiz sonuç izin anlamına gelmez. [Kurulum ve test](../../sdk/node/examples/dealer-panel/README.md).
