# NetOpenX Kit

[English](README.en.md) · [![Synthetic acceptance](https://github.com/kefyusuf/netopenx-kit/actions/workflows/synthetic-acceptance.yml/badge.svg?branch=main)](https://github.com/kefyusuf/netopenx-kit/actions/workflows/synthetic-acceptance.yml) · [MIT](LICENSE)

Logo Netsis entegrasyon akışlarını öğrenmek için çok dilli yerel demo: katalog, depo stoku, bayi fiyatı, bayi paneli ve sipariş aktarımı.

**v0.2.0-alpha.1 · Sentetik veri.** Yalnızca yerel simülatörle çalışır. Gerçek Netsis kimlik doğrulaması, alan eşlemesi ve canlı okuma/yazma henüz yok. Logo Yazılım’ın resmî paketi değildir.

## Bayi panelini Docker ile aç

Git, Docker Engine 28+ ve Compose eklentisi gerekir. Makineye PHP veya Node.js kurman gerekmez.

~~~sh
git clone https://github.com/kefyusuf/netopenx-kit.git
cd netopenx-kit
docker compose up --build
~~~

[http://127.0.0.1:8780](http://127.0.0.1:8780) adresini aç. Örnek depo stokunu, iki farklı miktar için birim fiyatı ve bekleyen bayi siparişini görebilirsin. Panel salt okunur; sipariş yazma ve isteğe bağlı limit ön kontrolü kapalıdır. Durdurmak için ikinci terminalde, aynı klasörden `docker compose down` çalıştır.

## Docker olmadan bir SDK dene

| SDK | Sentetik demoda neler var? |
| --- | --- |
| [Node.js · JavaScript ve TypeScript](sdk/node/README.tr.md) | Katalog, stok, fiyat, beş bayi okuması ve ayrı profil/limit ile sipariş demoları |
| [Düz PHP](sdk/php/README.md) · [Laravel](sdk/laravel/README.md) | Katalog, stok, fiyat, bayi okumaları, profil/limit ve sipariş simülasyonu |
| [Go](sdk/go/README.md) | Katalog, stok, fiyat ve beş bayi okuması |
| [Ruby](sdk/ruby/README.md) · [Rust](sdk/rust/README.md) | Sağlık ve depo stoku |

[Demo kapsamı ve kabul testleri](docs/tr/demo-kabul.md) · [Eski PHP için bağımsız JSON köprüsü](docs/tr/eski-php-dosya-koprusu.md) · [Sentetik sipariş ve mutabakat](sdk/node/examples/order-lab/README.md)

Her SDK kendi `examples/` ve `tests/` klasörüne sahip. Ortak HTTP davranış testleri `sdk/conformance/` altında. PHP ve Laravel ayrı Composer paketleri; örnekler bu repodan kurulur.

## Doğrulama

[GitHub Actions](https://github.com/kefyusuf/netopenx-kit/actions/workflows/synthetic-acceptance.yml) SDK kabul ve Docker panel testlerini sentetik veriyle çalıştırır. Gerçek Netsis uyumluluğu [ayrı test firması doğrulamasında](https://github.com/kefyusuf/netopenx-kit/issues/10) takip edilir.
