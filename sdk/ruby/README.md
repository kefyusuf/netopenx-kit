# Ruby ile NetOpenX Kit

[English](#english)

Ruby istemcisi yerel sahte ağ geçidinden **sağlık** ve **depo stoku**
okur. Ruby 3.3 (Net::HTTP, JSON) ve PHP 8.3+ CLI gerekir. Gem yükleme
veya Rails gerekmez. Veri sentetiktir; bu istemci gerçek ERP veya sipariş
yazma uçlarına bağlanmaz.

Proje kökünde ilk terminal:

~~~sh
php -S 127.0.0.1:8747 -t sdk/php/services/gateway/public sdk/php/services/gateway/router.php
~~~

İkinci terminal:

~~~sh
export NETOPENX_GATEWAY_URL=http://127.0.0.1:8747 NETOPENX_GATEWAY_TOKEN=demo-a
ruby sdk/ruby/gateway.rb health
ruby sdk/ruby/gateway.rb stock DEMO-SKU W1
ruby sdk/ruby/gateway.rb stock DEMO-SKU EXACT
ruby sdk/ruby/examples/stock.rb
~~~

PowerShell'de aynı değişkenleri `$env:NETOPENX_GATEWAY_URL = 'http://127.0.0.1:8747'`
ve `$env:NETOPENX_GATEWAY_TOKEN = 'demo-a'` ile ayarlayın. W1 miktarı
`"0.000"`, EXACT miktarı `"9007199254740993.001"` olarak döner.
Ulaşılamayan stok sıfır sayılmaz. Yerel Ruby testi PHP demo servisi veya ek
gem gerektirmez:

~~~sh
ruby sdk/ruby/tests/gateway_test.rb
~~~

Ortak test:

~~~sh
python sdk/conformance/runtime_stock_e2e.py ruby sdk/ruby/gateway.rb
~~~

## English

This dependency-free Ruby example reads health and warehouse stock from the
loopback synthetic gateway. The commands above return exact decimal strings for
zero stock and an amount beyond JavaScript's safe integer precision. Missing or
unavailable stock is not treated as zero. The shared test exercises the same
fixtures as the other SDKs. It is a read-only example, not a published gem
or a production ERP client.

The [stock example](examples/stock.rb) calls the Ruby client directly and prints
`9007199254740993.001 ADET`. Run `ruby sdk/ruby/tests/gateway_test.rb`
for the native tests without the PHP fixture.
