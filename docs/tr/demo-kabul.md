# Sentetik demo: kapsam ve kabul

[English](../en/demo-acceptance.md)

Her satır bu depodaki çalıştırılabilir **sentetik örneği** gösterir. Canlı
Netsis desteği veya her dilde aynı özellik seti anlamına gelmez.

| Çalıştırma yolu | Sağlık / stok | Kart / fiyat | Beş bayi okuması | Profil ve limit ön kontrolü | Sipariş / mutabakat |
|---|---|---|---|---|---|
| [Düz PHP](../../sdk/php/examples/standalone) | Gateway | Gateway | PHP CLI | PHP CLI | SQLite simülatörü |
| [Laravel](../../sdk/laravel/test-app) | Gateway | Gateway | Artisan | Artisan | SQLite simülatörü |
| [Node.js: JavaScript ve TypeScript](../../sdk/node/README.tr.md) | Gateway | Gateway | SDK + [panel](../../sdk/node/examples/dealer-panel/README.md) | SDK + panelde ayrı risk demosu | [Ayrı sipariş simülatörü](../../sdk/node/examples/order-lab/README.md) |
| [Go](../../sdk/go/README.md) | Gateway | Gateway | SDK + örnek CLI | — | — |
| [Ruby](../../sdk/ruby/README.md) | Gateway | — | — | — | — |
| [Rust](../../sdk/rust/README.md) | Gateway | — | — | — | — |

Beş okuma: bayi siparişleri, portal onayı bekleyenler, cari hareketler,
vadesi gelmemiş açık evrak ve iadeler düşüldükten sonra en çok satın alınan
ürünler. Sipariş detayı PHP/Laravel örneğinde ayrıca bulunur. Eski PHP
[dosya köprüsü](eski-php-dosya-koprusu.md), paket kurmadan JSON üretip ayrı
bir işçiye teslim eder.

## Ortak olan ne?

Her SDK kendi `examples/` ve `tests/` klasörlerine sahiptir. Arayüz,
tipler, hata yönetimi, framework kurulumu ve test biçimi SDK’ya aittir.
`sdk/conformance/` yalnızca desteklenen özellikler için ortak HTTP
sonuçlarını karşılaştırır. Örneğin doğrulanmış sıfır stok "0.000" iken
ulaşılamayan stok bir hatadır. Desteklenmeyen özellik o SDK’ya uygulanmaz.
Docker isteğe bağlıdır; yerel çalıştırma korunur.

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
