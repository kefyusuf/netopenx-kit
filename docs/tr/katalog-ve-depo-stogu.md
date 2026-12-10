# Katalog ve depo bazlı stok

Bu adım yerel sahte ERP üzerinde çalışır. Gerçek müşteri MSSQL veya Netsis ortamına bağlanmaz.

README’deki sahte servisi başlatıp her iki örneğe Composer kurulumu yaptıktan sonra:

~~~bash
php sdk/php/examples/standalone/bin/netopenx catalog:show DEMO-SKU
php sdk/php/examples/standalone/bin/netopenx stock:show DEMO-SKU DEMO-FIRM MAIN W1

php sdk/laravel/test-app/artisan netsis:catalog:show DEMO-SKU
php sdk/laravel/test-app/artisan netsis:stock:show DEMO-SKU DEMO-FIRM MAIN W1
~~~

- Ürün kartı: kod, ad, barkod (baştaki sıfırlar korunur), birim, aktiflik ve özellikler. Bu kart, depoda ürün olduğunu göstermez.
- Stok: firma, şube, depo ve stok kodu birlikte eşleşir. Örnekte fiziksel miktar "12.500", rezerve "2.250" ve satılabilir "10.250" gelir. Sayılar noktalı, üç ondalıklı metindir; float ile çıkarma yapılmaz. Ölçü birimi bu mock’ta ürünün temel birimidir; canlı tarafta dönüşüm ve rezervasyon kuralı ayrıca teyit edilir. Demo politikası: en az sıfır olmak üzere fiziksel eksi rezerve. Negatif fiziksel miktar saklanır; satılabilir miktar sıfırın altına düşmez.
- Gözlem anı UTC’dir. 5 dakikadan eski veri "stale"; saati 5 saniyeden fazla ileride, kapsamı yanlış veya gövdesi bozuk veri "invalid_response". Bu sonuçlarda miktar verilmez.
- EMPTY deposunda taze ve doğrulanmış üç sıfır döner. OFFLINE deposu "unavailable", bilinmeyen depo "not_found", yetkisiz firma "forbidden". Bunlar birbirinin yerine geçmez.
- Çıkış kodları: 0 bilinen veri; 2 geçersiz istek/erişim yok/kayıt yok; 3 bağlantı, tazelik veya veri sözleşmesi sorunu. Mevcut item:show komutunun çıktısı değiştirilmedi.

## Gerçek sisteme geçiş

[Polaris kataloğunda](https://polaris.logo.cloud/product/netsis-uyarlama-araclari/803cd896-76fe-4472-9cc8-88f3ad12e44b) Items ürün kartı içindir. Bu repodaki /demo/warehouse-availability adresi yalnızca yerel sahte servise aittir; gerçek depo uç noktası olarak kullanılmamalı. Hedef sürümde depo, rezervasyon ve ölçü birimi davranışı doğrulanmadan REST’e geçiş veya sipariş kabulü yapılmaz.

İlk karşılaştırma: aynı ürün, firma, şube, depo ve temel birimde salt-okunur MSSQL ile doğrulanmış REST yanıtını yakın zamanlı kaydet. Alan, değer, gözlem zamanı ve kaynak farklarını listele. Uyuşmazlıkta otomatik kaynak değiştirme yok. Fiyat ve sipariş anındaki limit hesabı sonraki aşamalar.
