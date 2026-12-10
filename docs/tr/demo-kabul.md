# Sentetik demo: senaryolar ve kabul

[English](../en/demo-acceptance.md)

PHP, Laravel, JavaScript, TypeScript, Go, Ruby ve Rust örnekleri aynı
senaryoları kendi istemci kodlarıyla çalıştırır. Ortak olan veri, HTTP
sözleşmesi ve beklenen sonuçtur. Arayüz, tipler ve hata yönetimi dile özgü
kalır. Docker bayi paneli ayrı, salt okunur bir Node.js örneğidir.

## Tek bir SDK ile dene

Repo kökünde aşağıdaki örneği çalıştır. Python 3.12 ve PHP 8.4 CLI
(cURL, PDO SQLite ve mbstring) gerekir. Node.js için 24+, Go için 1.25+,
Ruby için 3.3, Rust için 1.96 kullan. Windows’ta tam kabul testi için
Bash/WSL kullan. PHP ve Laravel senaryolarından önce ilgili örneğin
bağımlılıklarını kur:

~~~sh
composer install --working-dir=sdk/php/examples/standalone
composer install --working-dir=sdk/laravel/test-app
~~~

~~~sh
python sdk/conformance/demo_parity.py node-js --show-results
~~~

`node-js` yerine `php`, `laravel`, `node-ts`, `go`, `ruby` veya
`rust` yazabilirsin. Her çalıştırma üç yerel fixture servisini ve geçici
SQLite dosyalarını kendi başlatır ve temizler; ERP bilgisi istemez.
Okuma ve sipariş simülatörleri farklı fixture’lar kullanır; okuma
senaryosundaki sıfır stok, yazma denemesinin başlangıç stokunu belirlemez.

## Her SDK’da doğrulanan işler

- Ürün kartı, depo stoku (tam ondalık değer ve doğrulanmış sıfır) ve iki fiyat kademesi
- Bayi siparişi ve portal onayı bekleyenler, cari hareketleri, vadesi gelmemiş evrak ve en çok alınan ürünler
- Bayi profili, bayi ayrımı ve yazma yetkisi vermeyen limit ön kontrolü
- Limit reddinde belge oluşmaması; kabul, tekrarda aynı belge, farklı içerikte çakışma ve kayıp yanıttan sonra salt okunur mutabakat

Daha derin, dile özgü testler ilgili SDK’nın `tests/` klasöründedir.

## Temiz kopyada kabul

Bash/WSL kullanın. PHP 8.4 (cURL, PDO SQLite), Composer 2, Node.js 24+ ve npm, PATH üzerinde TypeScript 5.9,
Go 1.25+, Ruby 3.3, Rust 1.96 (Cargo + rustfmt) ve Python 3 gerekir.

~~~sh
python -m pip install -r sdk/conformance/requirements.txt
bash sdk/conformance/acceptance.sh
~~~

Testler uygun araçlarla paket derler veya kurar ve yalnızca yerel sentetik
servislere ürün isteği gönderir. Sağlık, stok ve fiyat için paylaşılan
sözleşme; bayi ayrımı; belirsiz verinin sıfıra dönüşmemesi; JavaScript ve
TypeScript paket kurulumları; siparişin tekrarlanması, yanıtın kaybolması
ve ikinci belge yazılmadan mutabakat doğrulanır. Tarayıcı görsel kontrolü,
performans ve üretim uyumluluğu bu kapının parçası değildir.

Gerçek ERP doğrulaması için [ayrı test firması ve sürüm doğrulaması (#10)](https://github.com/kefyusuf/netopenx-kit/issues/10)
gerekir. Yayın, paket kaydı ve üretim dağıtımı ayrı kararlardır.
