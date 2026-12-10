# Ruby ile NetOpenX Kit

[English](#english) · [Okuma sözleşmesi](../../contracts/v1/openapi.json) ·
[Sipariş simülasyonu sözleşmesi](../../contracts/simulation/v1/openapi.json)

Ruby 3.3 ve PHP 8.3+ CLI kullanır. Profil, kredi ön izlemesi ve sipariş
simülasyonu için PHP cURL; simülasyon için ayrıca PDO SQLite gerekir. Gem,
Rails veya Composer kurulumu gerekmez. Tüm örnekler sentetiktir ve yalnızca
`http://127.0.0.1:PORT` adreslerini kabul eder.

## Yerel demo

Depo kökünden, Bash/WSL'de ilk terminalde geçici bir klasör oluşturun. Çıktıdaki
yolu üçüncü terminalde kullanmak üzere not edin:

~~~sh
DEMO_STATE="$(mktemp -d)"
printf '%s\n' "$DEMO_STATE"
NETOPENX_MOCK_ORDER_DB="$DEMO_STATE/erp.sqlite" NETOPENX_MOCK_TEST_LOST_REFERENCE=RUBY-LOST \
  php -S 127.0.0.1:8746 sdk/php/tests/mock-router.php
~~~

İkinci terminalde salt okunur ağ geçidini başlatın:

~~~sh
NETOPENX_PREVIEW_FIXTURE_URL=http://127.0.0.1:8746 \
  php -S 127.0.0.1:8747 -t sdk/php/services/gateway/public sdk/php/services/gateway/router.php
~~~

Üçüncü terminalde, ilk terminalin yazdırdığı geçici klasörle ayrı sipariş
simülasyonunu başlatın:

~~~sh
export NETOPENX_ORDER_LAB_STATE_DIR=/path/to/printed/temporary/directory
NETOPENX_ORDER_LAB_ENABLED=1 NETOPENX_ORDER_LAB_FIXTURE_URL=http://127.0.0.1:8746 \
  php -S 127.0.0.1:8748 -t sdk/php/services/order-lab/public sdk/php/services/order-lab/router.php
~~~

Dördüncü terminalde okuma örneklerini çalıştırın:

~~~sh
export NETOPENX_GATEWAY_URL=http://127.0.0.1:8747 NETOPENX_GATEWAY_TOKEN=demo-a
ruby sdk/ruby/examples/demo.rb health
ruby sdk/ruby/examples/demo.rb catalog DEMO-SKU
ruby sdk/ruby/examples/demo.rb stock DEMO-SKU W1
ruby sdk/ruby/examples/demo.rb stock DEMO-SKU EXACT
ruby sdk/ruby/examples/demo.rb price DEMO-SKU 9
ruby sdk/ruby/examples/demo.rb price DEMO-SKU 10
ruby sdk/ruby/examples/demo.rb orders 2026-12-01 2026-12-10 pending
ruby sdk/ruby/examples/demo.rb insights 2026-12-01 2026-12-10 TRY
ruby sdk/ruby/examples/demo.rb profile
ruby sdk/ruby/examples/demo.rb credit-preview DEMO-SKU 3 W1
~~~

Fiyat depo bağımsızdır; `price` depo parametresi almaz. Tarih aralığı iki ucu
da içerir. `orders` filtresi `all`, `pending`, `approved` veya `rejected`;
`insights` para birimi `TRY` veya `USD` olabilir. Stok ve parasal değerler
JSON dizgesidir; stok kaynağına ulaşılamaması sıfır miktar olarak gösterilmez.
Kredi ön izlemesi sipariş yazma yetkisi vermez.

Sipariş simülasyonu ayrı adres ve belirteç kullanır. İstemci okuma ağ geçidi
değişkenlerine geri dönmez:

~~~sh
export NETOPENX_ORDER_LAB_URL=http://127.0.0.1:8748 NETOPENX_ORDER_LAB_TOKEN=demo-a
ruby sdk/ruby/examples/demo.rb submit RUBY-OK DEMO-SKU 1 W1
ruby sdk/ruby/examples/demo.rb submit RUBY-LOST DEMO-SKU 1 W1
ruby sdk/ruby/examples/demo.rb reconcile RUBY-LOST
~~~

İlk sonuç sentetik bir `SIM-…` belge numarasıdır. İkinci sipariş simülasyonda
işlenir fakat yanıt kaybolduğu için `unknown` döner. İstemci kendiliğinden
yeniden göndermez. Aynı referansla `reconcile` kullanın; mutabakat yeni ERP
belgesi oluşturmaz. `no_local_record`, yazma işleminin hiç
gerçekleşmediğinin kanıtı değildir. Bağımsız bir deneme için yeni bir geçici
klasör kullanın.

Çıktı satırı sözleşmedeki JSON nesnesidir; istemci hataları `{"code":"…"}`
biçiminde ve çıkış kodu 2 ile döner. Siparişin `unknown` veya `denied`
durumu, başarılı bir HTTP yanıtındaki iş sonucu olduğundan çıkış kodu 0 alır.

Mevcut `ruby sdk/ruby/gateway.rb health`, `ruby sdk/ruby/gateway.rb stock DEMO-SKU W1`
ve [stok örneği](examples/stock.rb) çalışmaya devam eder. PowerShell'de ortam
değişkenleri `$env:NETOPENX_GATEWAY_URL = 'http://127.0.0.1:8747'` biçiminde
atanır. Diğer örneklerdeki değişkenleri de aynı şekilde ayarlayın.

~~~sh
ruby sdk/ruby/tests/gateway_test.rb
python sdk/conformance/demo_parity.py ruby
~~~

İlk test Ruby'nin standart kütüphanesiyle yerel sahte HTTP yanıtları kullanır;
PHP başlatmak gerekmez. İkinci test gerçek sentetik PHP servislerini geçici
dizinlerde kendisi başlatır.

## English

The Ruby 3.3 SDK uses standard-library HTTP and JSON only. The commands above
cover the complete synthetic demo: health, product card, stock, tiered price,
orders, dealer insights, profile, credit preview, and a separate order lab.
The PHP 8.3+ services require cURL for the profile, preview and lab, and PDO
SQLite for the lab. Start the fixtures from the repository root using the
commands above. Keep the read and write URLs and their Bearer tokens separate.
Pricing uses only SKU and quantity; stock and credit preview take a warehouse.

The CLI prints one JSON object. Exact stock amounts and monetary values stay
strings. Preview never authorizes a write. Submit never automatically retries:
after an ambiguous outcome, explicitly reconcile using the original reference.
The separate lab changes disposable SQLite state only. None of these examples
connect to a real ERP, and no gem is published.

Run `ruby sdk/ruby/tests/gateway_test.rb` for the native tests, or
`python sdk/conformance/demo_parity.py ruby` for end-to-end parity with the
local PHP fixtures.
