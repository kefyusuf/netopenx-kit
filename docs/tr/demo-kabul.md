# Sentetik demo: senaryolar ve kabul

[English](../en/demo-acceptance.md)

PHP, Laravel, JavaScript, TypeScript, Go, Ruby ve Rust örnekleri aynı
senaryoları kendi istemci kodlarıyla çalıştırır. Ortak olan veri, HTTP
sözleşmesi ve beklenen sonuçtur. Arayüz, tipler ve hata yönetimi dile özgü
kalır. Docker bayi paneli ayrı, salt okunur bir Node.js örneğidir.

## Tek bir SDK ile dene

[Ortak fixture’ı başlat](yerel-fixture.md) ve [SDK’nın yerel komutunu](../../README.md#kendi-sdknla-dene) çalıştır. Python yalnızca aşağıdaki otomatik karşılaştırmada gerekir.

## Diller arası karşılaştırma

`python sdk/conformance/demo_parity.py all` her SDK’nın kendi örneğini
çağırır ve aynı çıktıları karşılaştırır. Hepsi yerine `php`, `laravel`,
`node-js`, `node-ts`, `go`, `ruby` veya `rust` seçebilirsin.
`--show-results` eklemek sentetik yanıtları listeler. Çalıştırıcı her SDK
için yeni geçici durum açar ve yalnız kendi servislerini temizler.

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
