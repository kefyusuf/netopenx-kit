# Sahte ERP’de sipariş kabulü ve mutabakat

Sipariş ön kontrolü ile siparişi kabul eden kayıt işlemi farklıdır. Ön kontrol uygun dönmüş olsa bile kabul komutu sonucu devralmaz: demo ERP, stoğu ve cari limiti kendi SQLite işlemi içinde yeniden kontrol eder. Stok ve kredi harcayan sipariş sadece bu işlem başarıyla tamamlanırsa oluşur. Bu işlem aynı ERP dosyasını kullanan iki süreçte test edilir.

Bu özellik canlı Netsis’e bağlanmaz. Yerel fixture, bir ürün, bir depo, iki sentetik bayi, tam adet ve TRY içerir. Kullanılan fiyatlar ve limitler örnek kurallardır; kaydedilen belge SIM- ile başlar. İnceleme gerektiren karar belge oluşturmaz veya onay akışı başlatmaz.

## Çalıştırma

PHP CLI, Composer kurulumları, cURL ve bu örnek için PDO SQLite gerekli. İki veritabanı **ayrı** dosya olmalı; yalnızca bu demo için, web kökü dışındaki özel bir dizin seçin. Örnek komutlar Bash/WSL2 içindir.

~~~bash
# Terminal 1, repo kökü:
mkdir -p /tmp/netopenx-demo
NETOPENX_MOCK_ORDER_DB=/tmp/netopenx-demo/erp.sqlite php -S 127.0.0.1:8746 -t sdk/php/tests sdk/php/tests/mock-router.php

# Terminal 2, repo kökü (Composer kurulumlarından sonra):
export NETOPENX_DEMO_SUBJECT=MEMBER-A
export NETOPENX_ORDER_LEDGER=/tmp/netopenx-demo/local.sqlite
php sdk/php/examples/standalone/bin/netopenx order:submit DEMO-001 DEMO-SKU 3 W1
php sdk/laravel/test-app/artisan netsis:order:submit DEMO-001 DEMO-SKU 3 W1
php sdk/php/examples/standalone/bin/netopenx order:submit DEMO-002 DEMO-SKU 1 W1 lost-response
php sdk/laravel/test-app/artisan netsis:order:reconcile DEMO-002
~~~

İkinci komut ilk belgeyi yeniden kullanır. Üçüncü komut (temiz demo dosyalarında) belge yazılmış olsa bile yanıt beklerken unknown döner. Aynı referansı tekrar göndermek yeni POST atmaz. Son komut sadece okur; ERP kimliği, bayi kapsamı, referans ve içerik özeti uyuşursa sonucu yerelde kesinleştirir. Kayıt bulunamazsa unknown sürer. Aynı referansla değişen içerik conflict olur; başka bayi siparişine erişim verilmez.

## Sınırlar ve doğrulama

- Aktarım defteri yerel güvence, ERP kaydı ve kredi/stoğu güncelleyen işlem ise ayrı ve belirleyici kayıttır. Entegrasyon iki ayrı HTTP sunucusu kullansa bile ERP dosyası ortaktır.
- Kayıp yanıt, ERP kaydı bulunamaması, limit ret, inceleme ve stok ret durumları ayrıdır. Bir üretim sisteminde birden fazla satış kanalı, dış sipariş anahtarı, yerleşik risk kuralları ve kayıt anındaki bağlayıcı denetim ayrıca doğrulanmalıdır.
- İki bağımlılık kurulumu sonrasında php sdk/conformance/php/admission.php komutu iki yerel ERP sürecinde senaryoları çalıştırır. Daha eski salt-okunur ön kontrol ve sipariş örneği ayrı test edilir.
