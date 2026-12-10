# Ortak yerel sentetik servisler

[English](../en/local-fixtures.md)

Bash/WSL ve PHP 8.4 CLI (cURL, PDO SQLite) gerekir. Bu servisleri bir kez
başlattığında herhangi bir SDK kendi yerel komutuyla bağlanabilir. Diğer
diller, Docker ve Python gerekmez. ERP hesabı veya müşteri verisi kullanılmaz.

## Varsayılan: yalnızca okuma

İlk terminalde, repo kökünden:

~~~sh
bash sdk/php/services/local-fixtures.sh
~~~

İkinci terminalde:

~~~sh
export NETOPENX_GATEWAY_URL=http://127.0.0.1:8747 NETOPENX_GATEWAY_TOKEN=demo-a
~~~

[Kendi SDK komutunu](../../README.md#kendi-sdknla-dene) çalıştır. Örneğin
`ruby sdk/ruby/examples/demo.rb credit-preview DEMO-SKU 5 W1` limit reddi
gösterir, sipariş yazmaz.

## İsteğe bağlı: sipariş simülasyonu

İlk terminalde mevcut servisi Ctrl+C ile durdur ve açıkça yazma simülatörüyle başlat:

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
Ctrl+C yalnızca bu çalıştırıcının süreçlerini durdurur ve geçici durumu
temizler. Her çalıştırmada yeni veriyle başlarsın.

Servisler yalnızca `127.0.0.1` üzerinde çalışır. Port çakışırsa ilk
terminalde `NETOPENX_MOCK_PORT`, `NETOPENX_GATEWAY_PORT` veya
`NETOPENX_ORDER_LAB_PORT` değiştir; ikinci terminalde kullandığın URL’yi buna
göre güncelle. Windows PowerShell’de ortam değişkenleri için `$env:AD = 'değer'`
biçimini kullan (WSL ile çalıştırıyorsan örneği de aynı WSL ortamında çalıştır).
