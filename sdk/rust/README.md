# Rust ile NetOpenX Kit

[English](#english)

Rust 1.96 ve Cargo gerekir. Bu crate yayımlanmaz; bağımlılıklar Cargo.lock
ile sabittir. İki istemci de sadece açıkça belirtilen `http://127.0.0.1:PORT`
adreslerini kabul eder. Proxy ve yönlendirme kapalıdır. Bunlar sentetik demo
istemcileridir; gerçek Netsis / ERP bağlantısı yoktur.

## Ağ geçidini okuma

Repo kökünde PHP 8.3+ CLI ile:

~~~sh
php -S 127.0.0.1:8747 -t sdk/php/services/gateway/public sdk/php/services/gateway/router.php
~~~

İkinci terminalde:

~~~sh
export NETOPENX_GATEWAY_URL=http://127.0.0.1:8747 NETOPENX_GATEWAY_TOKEN=demo-a
cargo build --locked --manifest-path sdk/rust/Cargo.toml --example parity
demo=sdk/rust/target/debug/examples/parity

"$demo" health
"$demo" catalog DEMO-SKU
"$demo" stock DEMO-SKU W1
"$demo" stock DEMO-SKU EXACT
"$demo" price DEMO-SKU 10
"$demo" orders 2026-12-01 2026-12-10 all
"$demo" insights 2026-12-01 2026-12-10 TRY
~~~

`profile` ve `credit-preview` için gateway'i cURL uzantısıyla ve
`NETOPENX_PREVIEW_FIXTURE_URL=http://127.0.0.1:8746` ayarıyla yeniden başlatın.
Bunun için 8746 portunda şu sentetik servis çalışmalıdır:

~~~sh
php -S 127.0.0.1:8746 sdk/php/tests/mock-router.php
~~~

~~~sh
"$demo" profile
"$demo" credit-preview DEMO-SKU 3 W1
~~~

Fiyat komutu depo almaz. Depo miktarları `"0.000"` ve
`"9007199254740993.001"` olarak; para tutarları da ondalık metin olarak
kalır. Erişim hatası sıfır stok anlamına gelmez. Kredi önizlemesi sipariş
yazma yetkisi vermez.

## Ayrı sipariş simülasyonu

PHP cURL ve PDO SQLite gerekir. Ağ geçidi yine salt okunurdur. Yukarıdaki
8746 servisini durdurun ve yeni, geçici bir dizinle başlatın:

~~~sh
state="$(mktemp -d)"
echo "$state"
NETOPENX_MOCK_ORDER_DB="$state/erp.sqlite" NETOPENX_MOCK_TEST_LOST_REFERENCE=RUST-LOST \
  php -S 127.0.0.1:8746 sdk/php/tests/mock-router.php
~~~

Ayrı bir terminalde, `state` değeri için önceki terminalin yazdırdığı
dizini kullanın:

~~~sh
read -r -p 'Geçici dizin: ' state
NETOPENX_ORDER_LAB_ENABLED=1 NETOPENX_ORDER_LAB_STATE_DIR="$state" \
  NETOPENX_ORDER_LAB_FIXTURE_URL=http://127.0.0.1:8746 \
  php -S 127.0.0.1:8748 -t sdk/php/services/order-lab/public sdk/php/services/order-lab/router.php
~~~

~~~sh
export NETOPENX_ORDER_LAB_URL=http://127.0.0.1:8748 NETOPENX_ORDER_LAB_TOKEN=demo-a
"$demo" submit RUST-OK DEMO-SKU 1 W1
"$demo" submit RUST-LOST DEMO-SKU 1 W1
"$demo" reconcile RUST-LOST
~~~

Bir yanıt kaybolursa `submit` yeniden gönderilmez. `unknown` sonucu için
aynı referansla açıkça `reconcile` çalıştırın. `no_local_record`, yazma
olmadığının kanıtı değildir. Demo bitince servisleri durdurun ve sadece
geçici demo dizinini silin.

PowerShell'de değişkenleri `$env:NETOPENX_GATEWAY_URL = 'http://127.0.0.1:8747'`
biçiminde ayarlayın; derlenen örneğin uzantısı `.exe` olur.

## English

The native parity example above prints contract JSON to stdout and exits 2
with a sanitized JSON code on errors. Gateway reads use
`NETOPENX_GATEWAY_URL` and `NETOPENX_GATEWAY_TOKEN`. The separate synthetic
order lab uses only `NETOPENX_ORDER_LAB_URL` and `NETOPENX_ORDER_LAB_TOKEN`.
Only literal IPv4 loopback with an explicit port is supported, with bounded
I/O and no proxies or redirects. An ambiguous submission returns `unknown`;
reconcile it explicitly by reference without retrying the POST.

Use disposable state for the lab. Without the local PHP fixture,
`profile` and `credit-preview` report `upstream_unavailable`.
The original `health` and `stock` binary commands and the direct
[stock example](examples/stock.rs) are also available.

The [tests](tests/) use isolated loopback listeners and do not need PHP:

~~~sh
cargo fmt --manifest-path sdk/rust/Cargo.toml --check
cargo test --locked --manifest-path sdk/rust/Cargo.toml
~~~
