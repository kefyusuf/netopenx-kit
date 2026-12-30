# NetOpenX Kit

[Yol haritası (English)](ROADMAP.md)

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

### Demo ve geri bildirim

![Sentetik bayi paneli: iki miktar fiyat kademesi, bekleyen siparis ve cari hareketler](docs/media/dealer-panel-demo.gif)

Yerel sentetik panelin gercek ekran kaydi; canli ERP verisi yoktur. Yukaridaki hizli baslangici dene. Kurulum basariliysa [#44'e kisa bir test notu](https://github.com/kefyusuf/netopenx-kit/issues/44) birak: isletim sistemi, commit (`git rev-parse --short HEAD`), panel veya SDK, sonuc ve yardim alip almadigin. Sorun varsa [sentetik demo kurulum raporu](https://github.com/kefyusuf/netopenx-kit/issues/new?template=synthetic-demo.yml) formunu kullan.

[Temiz kurulum kaniti (English)](docs/en/clean-install-evidence.md) test edilen ortam ve sinirlari gosterir; gercek Netsis dogrulamasi degildir.

## SDK rehberleri

Panelden ayrı çalışan ortak sentetik servisi repo kökünden başlat:

~~~sh
docker compose -f compose.fixtures.yaml up --build -d --wait
~~~

[PHP](sdk/php/README.md) · [Laravel](sdk/laravel/README.md) · [Node.js (JavaScript / TypeScript)](sdk/node/README.tr.md) · [Go](sdk/go/README.md) · [Ruby](sdk/ruby/README.md) · [Rust](sdk/rust/README.md)

[Docker’sız kurulum, durdurma ve sipariş simülasyonu](docs/tr/yerel-fixture.md)

## Mimari ve doğrulama

- [HTTP sözleşmeleri](contracts/v1/) ortak veri biçimlerini tanımlar. Her SDK’nın [kendi örnekleri ve testleri](sdk/) vardır.
- [Mimari rehber](docs/tr/ag-gecidi-sozlesmesi.md) okuma servisiyle ayrı, geçici yazma simülatörünün sınırlarını açıklar.
- [Demo senaryoları ve kabul testi](docs/tr/demo-kabul.md) temiz kurulum adımlarını gösterir. [GitHub Actions](https://github.com/kefyusuf/netopenx-kit/actions/workflows/synthetic-acceptance.yml) SDK’ların yerel testlerini, Docker panel testini ve Docker SDK servis testini ayrı işler olarak çalıştırır.

Tek bir SDK’nın testlerini çalıştırmak için örneğin `bash sdk/ruby/tests/run.sh` kullan. Diğer SDK’lar da kendi `tests/run.sh` girişine sahip.

## Katkı ve lisans

[Katkı rehberi](CONTRIBUTING.md) · [Hata bildir](https://github.com/kefyusuf/netopenx-kit/issues) · [MIT lisansı](LICENSE)

Hata raporuna çalıştırdığın komutu, SDK ve sürümünü, beklenen ve gözlenen sonucu ekle. Müşteri verisi, ERP adresi ve erişim bilgisi paylaşma.
