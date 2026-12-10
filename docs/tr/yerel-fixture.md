# Ortak yerel sentetik servisler

[English](../en/local-fixtures.md)

Ortak servisleri Docker ile veya bilgisayarında doğrudan başlatabilirsin.
Her SDK örneği kendi çalışma ortamını kullanır. ERP hesabı ve müşteri verisi gerekmez.

## Docker ile (PowerShell, Bash veya WSL)

Docker Engine 28+ veya güncel Docker Desktop ve Compose gerekir. Repo kökünde:

~~~sh
docker compose -f compose.fixtures.yaml up --build -d --wait
~~~

Salt okunur ağ geçidi: `http://127.0.0.1:8747`. Ana makinede PHP veya
Bash gerekmez; iç mock sunucusu dışarı açılmaz. Panel ayrı kalır ve
`docker compose up --build` ile 8780’de çalışmaya devam eder.

Sipariş simülasyonunu da açmak için:

~~~sh
docker compose -f compose.fixtures.yaml --profile orders up --build -d --wait
~~~

Varsayılan başlatma sipariş servisini açmaz. Profil ile başlattığında servis
`http://127.0.0.1:8748` üzerinde çalışır. Geçici SQLite verisi konteyner durduğunda silinir. İkisini de durdurmak için:

~~~sh
docker compose -f compose.fixtures.yaml --profile orders down
~~~

## Docker olmadan (Bash veya WSL)

PHP 8.4+ CLI, cURL ve PDO SQLite gerekir. Repo kökünde salt okunur modu başlat:

~~~sh
bash sdk/php/services/local-fixtures.sh
~~~

## SDK’yı bağla

İkinci terminalde:

~~~sh
export NETOPENX_GATEWAY_URL=http://127.0.0.1:8747 NETOPENX_GATEWAY_TOKEN=demo-a
~~~

[SDK rehberindeki komutu](../../README.md#sdk-rehberleri) çalıştır. Örneğin
`ruby sdk/ruby/examples/demo.rb credit-preview DEMO-SKU 5 W1` limit reddi
gösterir, sipariş yazmaz.

## İsteğe bağlı: sipariş simülasyonu

Docker’sız çalıştırıyorsan ilk terminalde servisi Ctrl+C ile durdur ve yazma simülatörüyle başlat:

~~~sh
bash sdk/php/services/local-fixtures.sh --order-lab
~~~

İkinci terminalde, okuma değişkenlerine ek olarak:

~~~sh
export NETOPENX_ORDER_LAB_URL=http://127.0.0.1:8748 NETOPENX_ORDER_LAB_TOKEN=demo-a
ruby sdk/ruby/examples/demo.rb submit PARITY-LOST DEMO-SKU 1 W1
ruby sdk/ruby/examples/demo.rb reconcile PARITY-LOST
~~~

İlk sipariş komutu sentetik kayıp yanıtı, ikinci komut yeni sipariş
yazmadan mutabakatı gösterir. Diğer SDK’larda kendi örnek komutunu kullan.
Docker’sız modda Ctrl+C yalnızca bu çalıştırıcının süreçlerini durdurur ve geçici durumu
temizler. Her çalıştırmada yeni veriyle başlarsın.

Servisler yalnızca `127.0.0.1` üzerinde çalışır. Docker’sız başlatmada port çakışırsa ilk
terminalde `NETOPENX_MOCK_PORT`, `NETOPENX_GATEWAY_PORT` veya
`NETOPENX_ORDER_LAB_PORT` değiştir; ikinci terminalde kullandığın URL’yi buna
göre güncelle. Windows PowerShell’de ortam değişkenleri için `$env:AD = 'değer'`
biçimini kullan (WSL ile çalıştırıyorsan örneği de aynı WSL ortamında çalıştır).
