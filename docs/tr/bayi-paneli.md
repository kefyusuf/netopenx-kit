# Bayi paneli: salt okunur demo

Bu örnekler Laravel ve bağımsız PHP için aynı JSON'u döndürür. Bir test öznesi tanımlayın: `NETOPENX_DEMO_SUBJECT=MEMBER-A`. PowerShell'de `$env:NETOPENX_DEMO_SUBJECT = "MEMBER-A"`. Gerçek uygulamada özne, doğrulanmış sunucu oturumundan gelmelidir; bayinin gönderdiği cari kodu veya demo kimliğini kullanmayın.

Proje kökünde, bağımsız örneğin Composer kurulumu tamamlandıktan sonra:

~~~bash
php examples/standalone/bin/netopenx panel:orders 2026-12-01 2026-12-10
php examples/standalone/bin/netopenx panel:orders 2026-12-01 2026-12-10 pending
php examples/standalone/bin/netopenx panel:order B2B-A-001
~~~

Laravel karşılığı: `php tests/laravel/artisan netsis:panel:orders 2026-12-01 2026-12-10 pending`. Aralık sınırları dahildir. Portal onayı, ERP onayı ve teslimat üç ayrı alandır. Detayda onay geçmişi ve kısmi teslim miktarı gösterilir. Miktarlardaki `_milli` son eki 1/1000 birimdir. Başka bayiye ait veya olmayan sipariş aynı `not_found` sonucunu verir.

Bu sabit geçmiş verileri, yazma demosunun SQLite kayıtlarına bağlı değildir. NetOpenX REST alanları test firmasında doğrulanmalıdır. Komutlar canlı ortama bağlanmaz. Test: `php tests/panel-orders.php`.
