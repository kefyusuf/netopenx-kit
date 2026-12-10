# Bayi paneli: salt okunur demo

Bu örnekler Laravel ve bağımsız PHP için aynı JSON'u döndürür. Bir test öznesi tanımlayın: `NETOPENX_DEMO_SUBJECT=MEMBER-A`. PowerShell'de `$env:NETOPENX_DEMO_SUBJECT = "MEMBER-A"`. Gerçek uygulamada özne, doğrulanmış sunucu oturumundan gelmelidir; bayinin gönderdiği cari kodu veya demo kimliğini kullanmayın.

Proje kökünde, bağımsız örneğin Composer kurulumu tamamlandıktan sonra:

~~~bash
php sdk/php/examples/standalone/bin/netopenx panel:orders 2026-12-01 2026-12-10
php sdk/php/examples/standalone/bin/netopenx panel:orders 2026-12-01 2026-12-10 pending
php sdk/php/examples/standalone/bin/netopenx panel:order B2B-A-001
~~~

Laravel karşılığı: `php sdk/laravel/test-app/artisan netsis:panel:orders 2026-12-01 2026-12-10 pending`. Aralık sınırları dahildir. Portal onayı, ERP onayı ve teslimat üç ayrı alandır. Detayda onay geçmişi ve kısmi teslim miktarı gösterilir. Miktarlardaki `_milli` son eki 1/1000 birimdir. Başka bayiye ait veya olmayan sipariş aynı `not_found` sonucunu verir.

Bu sabit geçmiş verileri, yazma demosunun SQLite kayıtlarına bağlı değildir. NetOpenX REST alanları test firmasında doğrulanmalıdır. Komutlar canlı ortama bağlanmaz. Test: `php sdk/conformance/php/panel-orders.php`.

## Cari hareketleri ve vadesi gelmemiş evrak

~~~bash
php sdk/php/examples/standalone/bin/netopenx panel:statement TRY 2026-12-04 2026-12-10
php sdk/php/examples/standalone/bin/netopenx panel:open-documents TRY 2026-12-10
~~~

Laravel için aynı argümanları `netsis:panel:statement` veya `netsis:panel:open-documents` ile kullanın. Ekstre tarih aralığından önceki açılış bakiyesini, borç/alacak satırlarını, yürüyen ve kapanış bakiyesini verir. TRY ve USD toplanmaz; `_minor` sent/kuruş gibi en küçük birimi ifade eder. Pozitif bakiye bayinin borcudur.

Vadesi bugün veya geçmiş evrak bu listeye girmez. 10.000 TL'lik evraka kesim tarihine kadar işlenen 4.000 TL ödeme düşülür ve 6.000 TL gösterilir. Kapatılmış evrak ve kesimden sonra girilmiş hareketler alınmaz. Demo yalnızca evraka açıkça dağıtılan ödemeyi kullanır; gerçek eşleştirme Netsis'in hesap kapatma kurallarıyla doğrulanmalıdır. Test: `php sdk/conformance/php/panel-finance.php`.

## En çok satın alınan ürünler

~~~bash
php sdk/php/examples/standalone/bin/netopenx panel:top-products 2026-12-01 2026-12-10 5
php sdk/laravel/test-app/artisan netsis:panel:top-products 2026-12-01 2026-12-10 5
~~~

Sıralama ciroya göre değil, seçili aralıkta işlenmiş net satış miktarına göredir. Örnekte 6 adetlik iki paket 12 adettir; 2,500 adet iade sonrası sonuç 9,500 adettir. İade kendi kayıt tarihinde düşer. İptaller, bekleyenler ve net miktarı sıfır ya da negatif ürünler listelenmez. Eşitlikte SKU artan sırada. Varsayılan limit 10, en fazla 50. Demo tüm ürünlerde adet kullanır; farklı temel birimler (ör. kg ve adet) varsa üretim raporunda bunları ayrı gruplamak gerekir. Test: `php sdk/conformance/php/panel-ranking.php`.

## Canlıya geçmeden önce

- Sipariş belgesi, onay ve sevk durumlarını müşteri sürümünün test firmasında karşılaştırın. Portal onayı ile ERP onayı aynı alana yazılmamalı.
- Aynı örnek cari için ekstreyi ve vade raporunu muhasebenin Netsis ekranıyla eşleştirin. Açık tutar doğrudan toplam bakiyeden çıkarılamaz.
- Fatura ve iade belge tiplerini, kayıt saat dilimini, miktar birimlerini ve erişim yetkilerini doğrulayın. Ulaşılmayan veriyi boş liste veya sıfır diye göstermeyin.
