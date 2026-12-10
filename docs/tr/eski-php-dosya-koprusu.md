# Eski PHP projesi için bağımsız JSON köprüsü

Ana uygulama sadece dosya üretir. Ayrı PHP CLI süreci, aynı paketin sipariş kabulü simülasyonunu çalıştırır; ERP parolası, Laravel ve entegrasyonun Composer yükleyicisi ana projeye girmez. Bu sürüm yalnızca yerel sahte ERP içindir.

## Yerel kurulum

PHP 8.3+ CLI, cURL, PDO SQLite ve Composer 2 ile modern örneği kurun. Testler PHP 8.4 üzerinde çalıştırıldı. Üreticinin küçük yardımcı dosyası Composer gerektirmez; eski müşteri PHP sürümünde ayrıca doğrulanmalıdır.

Bash/WSL2 örneği:

~~~bash
composer install --working-dir=sdk/php/examples/standalone
umask 077
export SPOOL=/tmp/netopenx-legacy-demo
mkdir -p "$SPOOL"/{inbox,processing,results,rejected}
NETOPENX_MOCK_ORDER_DB="$SPOOL/mock-erp.sqlite" php -S 127.0.0.1:8746 -t sdk/php/tests sdk/php/tests/mock-router.php
~~~

İkinci terminalde, repo kökünden:

~~~bash
export SPOOL=/tmp/netopenx-legacy-demo
export NETOPENX_DEMO_SUBJECT=MEMBER-A
export NETOPENX_ORDER_LEDGER="$SPOOL/order-ledger.sqlite"
php -r 'require "sdk/php/examples/legacy-producer/publish.php"; exit(netopenx_publish_job(getenv("SPOOL")."/inbox", array("schema_version"=>1,"reference"=>"LEGACY-001","sku"=>"DEMO-SKU","quantity"=>1,"warehouse"=>"W1")) ? 0 : 1);'
php sdk/php/examples/standalone/bin/legacy-spool "$SPOOL" drain
cat "$SPOOL/results/LEGACY-001.json"
# Yalnız belirsiz veya yarım kalan işte, operatör komutu:
php sdk/php/examples/standalone/bin/legacy-spool "$SPOOL" reconcile LEGACY-001
~~~

## Dosya sözleşmesi ve arıza davranışı

- Bir dosya en fazla 4 KiB. Adı dış sipariş referansı ile aynı: LEGACY-001.json. Şema sürümü, referans, SKU, tam adet ve depo dışında alan kabul edilmez. Bayi, servis adresi, şifre, fiyat veya hata senaryosu dosyadan seçilemez.
- Yardımcı, dosyayı aynı dizinde tamamlar ve hard link ile tek adımda görünür yapar; var olan gelen dosyanın üzerine yazmaz. Geçici dosyalar okunmaz. Aynı dosya sistemi üzerindeki özel dizinleri kullanın (ağ paylaşımı/NFS değil). Örnek aynı işletim sistemi hesabı içindir: farklı hesaplar kullanılacaksa sadece gerekli inbox ve sonuç erişimini sistem yöneticisi sağlamalı; üreticiye işlem ve ayar dizinlerinde yazma hakkı vermeyin.
- Aynı spool için tek çalışan iş alır. İş dosyası önce processing dizinine taşınır. Sonuç atomik olarak yazılır; tekrar gelen referans rejected dizinine ayrılır ve ilk sonuç korunur. Her çalışmada en fazla 50 iş ele alınır.
- Çalışan süreç kesilirse processing içindeki dosya kendiliğinden yeniden gönderilmez. Sabit bayi ve ERP kimliği altında sadece sorgulayan reconcile, sonucu doğrularsa .reconciled.json dosyasına ekler. İlk unknown sonucu saklanır. Kayıt bulunamazsa karar yine unknown kalır.
- Başarılı dosya bırakma sipariş kabulü değildir. Eski uygulama siparişi kaydedip dosya bırakmanın tek işlem olduğunu varsaymamalı. Üretimde işlem içi outbox veya düzenli eksik-iş mutabakatı ayrı doğrulanmalıdır. Demo saklama/temizlik ve çoklu sunucu kuyruğu sağlamaz.

Test: php sdk/php/tests/spool.php. Gerçek Netsis, dosya sisteminin çökme dayanıklılığı ve müşteri çalışma ortamı bu testlerle kanıtlanmaz.
