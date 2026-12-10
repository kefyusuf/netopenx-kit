# NetOpenX Kit: Ruby

[English](#english)

Bu Ruby örneği, ortak yerel sentetik servise bağlanan bir istemcidir.
Gereksinim: Ruby 3.3. Gerçek Netsis’e bağlanmaz.

## Yerel örneği çalıştır

İlk terminalde [ortak servisi Docker veya Bash ile](../../docs/tr/yerel-fixture.md) başlat. PHP kurmadan çalıştırmak için repo kökünden:

~~~sh
docker compose -f compose.fixtures.yaml up --build -d --wait
~~~

Repo kökünde ikinci terminal:

~~~sh
export NETOPENX_GATEWAY_URL=http://127.0.0.1:8747 NETOPENX_GATEWAY_TOKEN=demo-a
ruby sdk/ruby/examples/demo.rb catalog DEMO-SKU
ruby sdk/ruby/examples/demo.rb stock DEMO-SKU EXACT
ruby sdk/ruby/examples/demo.rb price DEMO-SKU 10
ruby sdk/ruby/examples/demo.rb orders 2026-12-01 2026-12-10 pending
ruby sdk/ruby/examples/demo.rb insights 2026-12-01 2026-12-10 TRY
ruby sdk/ruby/examples/demo.rb profile
ruby sdk/ruby/examples/demo.rb credit-preview DEMO-SKU 5 W1
~~~

Sipariş ve mutabakat için Docker’da `orders` profilini aç veya Docker’sız
başlatıcıda `--order-lab` kullan. [Başlatma komutları](../../docs/tr/yerel-fixture.md#isteğe-bağlı-sipariş-simülasyonu):

~~~sh
export NETOPENX_ORDER_LAB_URL=http://127.0.0.1:8748 NETOPENX_ORDER_LAB_TOKEN=demo-a
ruby sdk/ruby/examples/demo.rb submit PARITY-LOST DEMO-SKU 1 W1
ruby sdk/ruby/examples/demo.rb reconcile PARITY-LOST
~~~

`unknown` yanıtında siparişi tekrar gönderme; aynı referansla mutabakat sorgula.
Stok miktarı ve para değerleri hassasiyet için metin olarak döner.

## Test

~~~sh
ruby sdk/ruby/tests/gateway_test.rb
~~~

## English

Start the [shared local fixture](../../docs/en/local-fixtures.md) and run
the native Ruby examples above from the repository root. Only the separate,
explicitly enabled order lab accepts synthetic writes. The same reference
can be used for read-only reconciliation after an unknown result; do not
resubmit it automatically. The test command above is independent of the
other SDK runtimes.
