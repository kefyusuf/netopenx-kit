# NetOpenX Kit

[English](README.en.md) · [![Synthetic acceptance](https://github.com/kefyusuf/netopenx-kit/actions/workflows/synthetic-acceptance.yml/badge.svg?branch=main)](https://github.com/kefyusuf/netopenx-kit/actions/workflows/synthetic-acceptance.yml) · [MIT](LICENSE)

Logo Netsis entegrasyonu geliştiren ekipler için yerel bir referans proje. Bayi portalının stok, fiyat, cari ve sipariş akışlarını kendi dilinde dene; gerçek ERP’ye erişim veya müşteri verisi gerekmez.

**Alfa · Sentetik ERP.** Gerçek Netsis oturumu, alan eşlemesi ve canlı okuma/yazma desteklenmiyor. Logo Yazılım’ın resmî ürünü değildir. [Gerçek REST doğrulamasını takip et (#10)](https://github.com/kefyusuf/netopenx-kit/issues/10).

## Hızlı başlangıç

Git, Docker Engine 28+ ve Compose ile paneli aç:

~~~sh
git clone https://github.com/kefyusuf/netopenx-kit.git
cd netopenx-kit
docker compose up --build
~~~

[localhost:8780](http://127.0.0.1:8780) adresinde aynı ürün için iki adet kademesinin birim fiyatını, bekleyen siparişi ve cari hareketleri görürsün. Panel salt okunurdur; yazma simülatörü ayrı çalışır. Durdurmak için `docker compose down` kullan.

## Kendi SDK’nla dene

Repoyu klonladıktan sonra ortak sentetik servisleri Docker ile başlat. Bu komut PowerShell’de de çalışır; makineye PHP kurmak gerekmez:

~~~sh
docker compose -f compose.fixtures.yaml up --build -d --wait
~~~

[Docker’sız başlangıç, durdurma ve sipariş simülasyonu](docs/tr/yerel-fixture.md).
Her SDK için kendi çalışma ortamı gerekir; Docker burada ortak servisi çalıştırır.

İkinci terminalde, repo kökünden:

~~~sh
export NETOPENX_GATEWAY_URL=http://127.0.0.1:8747 NETOPENX_GATEWAY_TOKEN=demo-a
~~~

Sonra kendi SDK komutunu çalıştır. Ek gereksinimler ve PHP/Laravel için
Composer kurulumu ilgili rehberde. TypeScript için Node.js satırındaki
`node-js/demo.mjs` yolunu `node-ts/demo.mts` ile değiştir.

| SDK | Örnek komut | Kullanım rehberi |
| --- | --- | --- |
| PHP | `php sdk/php/examples/standalone/bin/gateway profile` | [PHP CLI](sdk/php/README.md) |
| Laravel | `php sdk/laravel/test-app/artisan netsis:demo profile` | [Artisan](sdk/laravel/README.md) |
| Node.js, JavaScript / TypeScript | `node sdk/node/examples/node-js/demo.mjs profile` | [Node.js](sdk/node/README.tr.md) |
| Go | `go -C sdk/go run ./examples/synthetic profile` | [Go](sdk/go/README.md) |
| Ruby | `ruby sdk/ruby/examples/demo.rb profile` | [Ruby](sdk/ruby/README.md) |
| Rust | `cargo run --locked --manifest-path sdk/rust/Cargo.toml --example parity -- profile` | [Rust](sdk/rust/README.md) |

[Sentetik fixture rehberi](docs/tr/yerel-fixture.md) isteğe bağlı sipariş yazma
simülatörünü de gösterir. Demo komutları için Python gerekmez.

Ortak akış: ürün kartı, depo stoku ve kademeli fiyat → bayi siparişleri, bekleyen onay, cari hareketler, vadesi gelmemiş evrak ve en çok alınan ürünler → bayi profili ve limit ön kontrolü → sipariş aktarımı, tekrar önleme ve kayıp yanıt sonrası mutabakat. Örneğin limit yetersizken sipariş belgesi oluşmadığı, yanıt kaybolduğunda ise ikinci yazma yapmadan belgenin bulunduğu görülebilir.

## Mimari ve doğrulama

- [HTTP sözleşmeleri](contracts/v1/) ortak veri biçimlerini tanımlar. Her SDK’nın [kendi örnekleri ve testleri](sdk/) vardır.
- [Mimari rehber](docs/tr/ag-gecidi-sozlesmesi.md) okuma servisiyle ayrı, geçici yazma simülatörünün sınırlarını açıklar.
- [Demo senaryoları ve kabul testi](docs/tr/demo-kabul.md) temiz kurulum adımlarını gösterir. [GitHub Actions](https://github.com/kefyusuf/netopenx-kit/actions/workflows/synthetic-acceptance.yml) SDK’ların yerel testlerini, Docker panel testini ve Docker SDK servis testini ayrı işler olarak çalıştırır.

Tek bir SDK’nın testlerini çalıştırmak için örneğin `bash sdk/ruby/tests/run.sh` kullan. Diğer SDK’lar da kendi `tests/run.sh` girişine sahip.

## Katkı ve lisans

[Katkı rehberi](CONTRIBUTING.md) · [Hata bildir](https://github.com/kefyusuf/netopenx-kit/issues) · [MIT lisansı](LICENSE)

Hata raporuna çalıştırdığın komutu, SDK ve sürümünü, beklenen ve gözlenen sonucu ekle. Müşteri verisi, ERP adresi ve erişim bilgisi paylaşma.
