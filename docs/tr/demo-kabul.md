# Sentetik demo: senaryolar ve kabul

[English](../en/demo-acceptance.md)

PHP, Laravel, JavaScript, TypeScript, Go, Ruby ve Rust örnekleri aynı
senaryoları kendi istemci kodlarıyla çalıştırır. Ortak olan veri, HTTP
sözleşmesi ve beklenen sonuçtur. Arayüz, tipler ve hata yönetimi dile özgü
kalır. Docker bayi paneli ayrı, salt okunur bir Node.js örneğidir.

## Tek bir SDK ile dene

[Ortak fixture’ı başlat](yerel-fixture.md) ve [SDK’nın yerel komutunu](../../README.md#kendi-sdknla-dene) çalıştır.

## Sentetik örneklerin kapsamı

- Ürün kartı, depo stoku (tam ondalık değer ve doğrulanmış sıfır) ve iki fiyat kademesi
- Bayi siparişi ve portal onayı bekleyenler, cari hareketleri, vadesi gelmemiş evrak ve en çok alınan ürünler
- Bayi profili, bayi ayrımı ve yazma yetkisi vermeyen limit ön kontrolü
- Limit reddinde belge oluşmaması; kabul, tekrarda aynı belge, farklı içerikte çakışma ve kayıp yanıttan sonra salt okunur mutabakat

Daha derin, dile özgü testler ilgili SDK’nın `tests/` klasöründedir.

## SDK testleri

Tek bir SDK için repo kökünden örneğin `bash sdk/ruby/tests/run.sh` çalıştır.
PHP, Laravel, Node.js, Go ve Rust için ilgili SDK’nın `tests/run.sh` girişini
kullan. Her komut kendi çalışma ortamını gerektirir; diğer diller gerekmez.
Bütün çalışma ortamları kuruluysa `bash sdk/acceptance.sh` bu bağımsız
testleri sırayla çalıştırır. Docker panel testi GitHub Actions’ta ayrı çalışır.

Gerçek ERP doğrulaması için [ayrı test firması ve sürüm doğrulaması (#10)](https://github.com/kefyusuf/netopenx-kit/issues/10)
gerekir. Yayın, paket kaydı ve üretim dağıtımı ayrı kararlardır.
