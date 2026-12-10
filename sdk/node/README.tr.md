# NetOpenX Kit: Node.js hızlı başlangıç

[Tarayıcıda çalışan bayi paneli demosu](examples/dealer-panel/README.md)

[English](README.md)

JavaScript ve TypeScript aynı ESM paketini kullanır. Demo için Node.js 24+ gerekir.
Composer kurulumu, npm kurulumu ve Netsis bağlantısı gerekmez.

## 1. Sahte servisi başlat

Repo kökünde Docker ile başlat. Ana makineye PHP kurman gerekmez.
[Docker’sız yol da var.](../../docs/tr/yerel-fixture.md#docker-olmadan-bash-veya-wsl)

~~~sh
docker compose -f compose.fixtures.yaml up --build -d --wait
~~~

## 2. JavaScript ve TypeScript örneklerini çalıştır

İkinci terminalde yine repo kökünden ortam değişkenlerini ayarla.

PowerShell:

~~~powershell
$env:NETOPENX_GATEWAY_URL = 'http://127.0.0.1:8747'
$env:NETOPENX_GATEWAY_TOKEN = 'demo-a'
~~~

Bash (Linux, macOS veya WSL):

~~~sh
export NETOPENX_GATEWAY_URL=http://127.0.0.1:8747
export NETOPENX_GATEWAY_TOKEN=demo-a
~~~

İki terminal türünde de aynı Node komutları çalışır:

~~~sh
node sdk/node/examples/node-js/gateway.mjs product DEMO-SKU
node sdk/node/examples/node-js/gateway.mjs stock DEMO-SKU W1
node sdk/node/examples/node-ts/gateway.mts price DEMO-SKU 10
~~~

Beklenen alanlar: barkod `0123456789012`, W1 depo stoku `0.000` ve
10 adet için birim fiyat `110000` kuruş (1.100,00 TL, KDV hariç).
Sıfır stok geçerli bir sonuçtur. Miktar ve fiyat değerleri hassasiyet
kaybını önlemek için metin olarak döner. Demo fiyatı sipariş onayı değildir.

## 3. Kendi Node projenize ekleyin

Demo sunucusu çalışırken kendi projenizde paketi yerel yoldan kurun:

~~~sh
npm install /path/to/netopenx-kit/sdk/node
~~~

Örnek ESM kullanımı (`.mjs`, ESM `.js` veya TypeScript):

~~~js
import { GatewayClient } from '@kefyusuf/netopenx-gateway';

const gateway = new GatewayClient('http://127.0.0.1:8747', 'demo-a');
const product = await gateway.product('DEMO-SKU');
const stock = await gateway.stock(product.sku, 'W1');
const quote = await gateway.price(product.sku, 10);
console.log(product.barcode, stock.available_quantity, quote.unit_price_minor);
~~~

Paket npm'e yayımlanmadı. Tarayıcı SDK'sı değildir ve yalnızca yerel demo
adresini kabul eder. [Köprü sözleşmesi ve testler](../../docs/tr/ag-gecidi-sozlesmesi.md)

Sentetik yazma ve mutabakat isteğe bağlı [Node.js sipariş simülatöründe](examples/order-lab/README.md) ayrı giriş noktasından çalışır. Varsayılan SDK salt okunurdur.

## Tam sentetik demo

[Ortak fixture’ı](../../docs/tr/yerel-fixture.md) başlat ve okuma değişkenlerini ayarla.
JavaScript ve TypeScript aynı istemciyi kullanır:

~~~sh
node sdk/node/examples/node-js/demo.mjs profile
node sdk/node/examples/node-ts/demo.mts insights 2026-12-01 2026-12-10 TRY
~~~

Sipariş ve mutabakat için aynı rehberdeki `--order-lab` adımını izle.
