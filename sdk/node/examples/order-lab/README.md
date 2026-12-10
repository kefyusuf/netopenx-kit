# Node.js sentetik sipariş ve mutabakat

[English](README.en.md) · [Ayrı simülasyon sözleşmesi](../../../../contracts/simulation/v1/openapi.json)

Bu örnek iki boş yerel SQLite dosyasıyla çalışır. Gerçek Netsis'e bağlanmaz.
Katalog ağ geçidi salt okunur kalır. PHP 8.3+ CLI, cURL, PDO SQLite ve
Node.js 24+ gerekir. npm ve Composer kurulumu gerekmez.

## 1. Sahte ERP'yi başlat

Repo kökünde yeni, boş bir çalışma dizini seçin. Aynı örneği tekrarlarken
önceki veriyi silmek yerine yeni bir dizin kullanın.

Bash/WSL:

~~~sh
mkdir -p .local-order-lab
export NETOPENX_MOCK_ORDER_DB="$PWD/.local-order-lab/erp.sqlite"
export NETOPENX_MOCK_TEST_LOST_REFERENCE=NODE-LOST
php -S 127.0.0.1:8746 sdk/php/tests/mock-router.php
~~~

PowerShell:

~~~powershell
New-Item -ItemType Directory -Force .local-order-lab
$env:NETOPENX_MOCK_ORDER_DB = Join-Path (Get-Location) '.local-order-lab/erp.sqlite'
$env:NETOPENX_MOCK_TEST_LOST_REFERENCE = 'NODE-LOST'
php -S 127.0.0.1:8746 sdk/php/tests/mock-router.php
~~~

## 2. Ayrı sipariş simülatörünü etkinleştir

İkinci terminalde yine repo kökünden. Özel çalışma dizininde entegrasyon
defteri olarak ayrı bir `attempts.sqlite` dosyası oluşturulur.

Bash/WSL:

~~~sh
export NETOPENX_ORDER_LAB_ENABLED=1
export NETOPENX_ORDER_LAB_FIXTURE_URL=http://127.0.0.1:8746
export NETOPENX_ORDER_LAB_STATE_DIR="$PWD/.local-order-lab"
php -S 127.0.0.1:8748 -t sdk/php/services/order-lab/public sdk/php/services/order-lab/router.php
~~~

PowerShell:

~~~powershell
$env:NETOPENX_ORDER_LAB_ENABLED = '1'
$env:NETOPENX_ORDER_LAB_FIXTURE_URL = 'http://127.0.0.1:8746'
$env:NETOPENX_ORDER_LAB_STATE_DIR = Join-Path (Get-Location) '.local-order-lab'
php -S 127.0.0.1:8748 -t sdk/php/services/order-lab/public sdk/php/services/order-lab/router.php
~~~

## 3. Yaz ve sonucu kontrol et

Üçüncü terminalde Bash için `export NETOPENX_ORDER_LAB_URL=http://127.0.0.1:8748 NETOPENX_ORDER_LAB_TOKEN=demo-a`.
PowerShell'de `$env:NETOPENX_ORDER_LAB_URL = 'http://127.0.0.1:8748'` ve
`$env:NETOPENX_ORDER_LAB_TOKEN = 'demo-a'`.

~~~sh
node sdk/node/examples/order-lab/cli.mjs submit NODE-OK DEMO-SKU 1 W1
node sdk/node/examples/order-lab/cli.mjs submit NODE-LOST DEMO-SKU 1 W1
node sdk/node/examples/order-lab/cli.mjs reconcile NODE-LOST
~~~

İlk komut bir SIM belgesi döndürür. İkincide simülatör belgeyi yazar
ancak yanıt gecikir; istemci `unknown` döndürür, **yeniden yazmaz**.
Üçüncü komut aynı referansı sorgulayarak belge numarasını bulur. Mutabakat
yalnızca ERP simülatörünü okur; gözlemi yerel entegrasyon defterine kaydedebilir.
Aynı referans ve içerik orijinal sonucu, değişen içerik `conflict`
döndürür. `no_local_record`, “ERP'ye hiç yazılmadı” garantisi değildir;
yeni yazıma gerekçe yapmayın. Sunucuları Ctrl+C ile durdurabilirsiniz.

JavaScript ve TypeScript aynı pakette `@kefyusuf/netopenx-gateway/order-lab`
alt yolunu kullanır. SDK sonucu durum alanına göre ayırır. Bu örnek npm'de
yayımlanmamıştır.

Node.js SDK testleri: `bash sdk/node/tests/run.sh`.
