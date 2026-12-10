# NetOpenX Kit: Rust

[English](#english)

Bu Rust örneği, ortak yerel sentetik servise bağlanan bir istemcidir.
Gereksinim: Rust 1.96 ve Cargo. Gerçek Netsis’e bağlanmaz.

## Yerel örneği çalıştır

İlk terminalde [ortak servisi Docker veya Bash ile](../../docs/tr/yerel-fixture.md) başlat. PHP kurmadan çalıştırmak için repo kökünden:

~~~sh
docker compose -f compose.fixtures.yaml up --build -d --wait
~~~

Repo kökünde ikinci terminal:

~~~sh
export NETOPENX_GATEWAY_URL=http://127.0.0.1:8747 NETOPENX_GATEWAY_TOKEN=demo-a
cargo run --locked --manifest-path sdk/rust/Cargo.toml --example parity -- catalog DEMO-SKU
cargo run --locked --manifest-path sdk/rust/Cargo.toml --example parity -- stock DEMO-SKU EXACT
cargo run --locked --manifest-path sdk/rust/Cargo.toml --example parity -- price DEMO-SKU 10
cargo run --locked --manifest-path sdk/rust/Cargo.toml --example parity -- orders 2026-12-01 2026-12-10 pending
cargo run --locked --manifest-path sdk/rust/Cargo.toml --example parity -- insights 2026-12-01 2026-12-10 TRY
cargo run --locked --manifest-path sdk/rust/Cargo.toml --example parity -- profile
cargo run --locked --manifest-path sdk/rust/Cargo.toml --example parity -- credit-preview DEMO-SKU 5 W1
~~~

Sipariş ve mutabakat için Docker’da `orders` profilini aç veya Docker’sız
başlatıcıda `--order-lab` kullan. [Başlatma komutları](../../docs/tr/yerel-fixture.md#isteğe-bağlı-sipariş-simülasyonu):

~~~sh
export NETOPENX_ORDER_LAB_URL=http://127.0.0.1:8748 NETOPENX_ORDER_LAB_TOKEN=demo-a
cargo run --locked --manifest-path sdk/rust/Cargo.toml --example parity -- submit PARITY-LOST DEMO-SKU 1 W1
cargo run --locked --manifest-path sdk/rust/Cargo.toml --example parity -- reconcile PARITY-LOST
~~~

`unknown` yanıtında siparişi tekrar gönderme; aynı referansla mutabakat sorgula.
Stok miktarı ve para değerleri hassasiyet için metin olarak döner.

## Test

~~~sh
cargo test --locked --manifest-path sdk/rust/Cargo.toml
~~~

## English

Start the [shared local fixture](../../docs/en/local-fixtures.md) and run
the native Rust examples above from the repository root. Only the separate,
explicitly enabled order lab accepts synthetic writes. The same reference
can be used for read-only reconciliation after an unknown result; do not
resubmit it automatically. The test command above is independent of the
other SDK runtimes.
