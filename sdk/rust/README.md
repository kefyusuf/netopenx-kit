# Rust ile NetOpenX Kit

[English](#english)

Bu örnek, yerel sahte ağ geçidinin **sağlık** ve **depo stoku** uçlarını
okur. Derleme için Rust 1.96 ve Cargo, demo servisi için PHP 8.3+ CLI gerekir.
Bağımlılıklar Cargo.lock ile sabittir. Uzak adres, proxy, yönlendirme ve
sipariş yazma desteklenmez. Crate yayımlanmaz.

İlk terminal, repo kökünden:

~~~sh
php -S 127.0.0.1:8747 -t sdk/php/services/gateway/public sdk/php/services/gateway/router.php
~~~

İkinci terminal:

~~~sh
export NETOPENX_GATEWAY_URL=http://127.0.0.1:8747 NETOPENX_GATEWAY_TOKEN=demo-a
cargo run --locked --manifest-path sdk/rust/Cargo.toml -- health
cargo run --locked --manifest-path sdk/rust/Cargo.toml -- stock DEMO-SKU W1
cargo run --locked --manifest-path sdk/rust/Cargo.toml -- stock DEMO-SKU EXACT
cargo run --locked --manifest-path sdk/rust/Cargo.toml --example stock
~~~

PowerShell'de değişkenleri `$env:NETOPENX_GATEWAY_URL = 'http://127.0.0.1:8747'`
ve `$env:NETOPENX_GATEWAY_TOKEN = 'demo-a'` ile ayarlayın. Depo miktarları
sırasıyla `"0.000"` ve `"9007199254740993.001"` olarak metindir.
Servise erişilememesi sıfır stok anlamına gelmez.

Yerel Rust testleri için `cargo test --locked --manifest-path sdk/rust/Cargo.toml`
komutunu çalıştırın. Testler PHP demo servisi gerektirmez.

Ortak uçtan uca test (Bash):

~~~sh
cargo build --locked --manifest-path sdk/rust/Cargo.toml
python sdk/conformance/runtime_stock_e2e.py sdk/rust/target/debug/netopenx-kit-rust
~~~

## English

This example reads health and warehouse stock from the local synthetic
gateway. The commands above preserve zero and a quantity beyond the safe
JavaScript integer range as exact decimal strings. The client has no redirect,
proxy, or write support and is not a production vendor client. Cargo.lock
pins the dependencies; the crate is not published.

The [stock example](examples/stock.rs) uses the crate directly and prints
`9007199254740993.001 ADET`. The [Rust tests](tests/) run with `cargo test
--locked --manifest-path sdk/rust/Cargo.toml` and need no PHP fixture.
