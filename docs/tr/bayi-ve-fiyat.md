# Bayi hesabı ve bayiye özel teklif

Bu adım yalnızca yerel sahte ERP’de çalışır. Uygulama, oturumdaki kullanıcıyı kendi tarafında bayi ve Netsis cari koduyla eşlemelidir. Panelden gelen bayi/cari koduna güvenilmez. Aşağıdaki ortam değişkeni, CLI demosunda iki sentetik kullanıcıyı seçmek için kullanılır. Üretim kimlik doğrulaması veya web oturumu değildir.

README’deki yerel sahte servisi ve Composer kurulumlarını hazırladıktan sonra:

~~~bash
NETOPENX_DEMO_SUBJECT=MEMBER-A php sdk/php/examples/standalone/bin/netopenx dealer:show
NETOPENX_DEMO_SUBJECT=MEMBER-A php sdk/php/examples/standalone/bin/netopenx price:show DEMO-SKU 3
NETOPENX_DEMO_SUBJECT=MEMBER-B php sdk/laravel/test-app/artisan netsis:price:show DEMO-SKU 3
NETOPENX_DEMO_SUBJECT=MEMBER-A php sdk/laravel/test-app/artisan netsis:price:show DEMO-SKU 10
~~~

- Bayi profili: bayi ve cari kodu, firma/şube, görüntülenen ad, aktiflik, fiyat listesi ve ödeme koşulu kodu. Limit ve risk kararı bu sonuçtan türetilmez.
- Örnek fiyatlar: A bayisine 3 adet için birim 1.200 TL, B’ye 1.350 TL. A, 10 adet eşiğinde 1.100 TL birim fiyat görür. `unit_price_minor` tam kuruş, miktar bu örnekte tam adettir. `vat_basis_points=2000` örnek %20 oranıdır; `vat_included=false` fiyatın KDV hariç olduğunu belirtir. Bunlar örnek veridir, vergi ve fiyat kuralı önerisi değildir.
- İstek yalnızca SKU ve miktarı taşır; sahte servis bayi kapsamını oturum belirtecinden çözer. İstemci yanıttaki bayi/cari/firma/şube ve miktar eşleşmesini kontrol eder. Başka bayinin fiyatı gösterilmez.
- Kimliği olmayan veya eşleşmeyen çağrı `forbidden`. Zamanı dolmuş fiyat `stale`, henüz başlamamış fiyat `not_effective`, alan eşleşmesi bozuk fiyat `invalid_response`. Bu durumlarda fiyat alanları verilmez.
- Teklif, fiyat rezervasyonu ya da sipariş onayı değildir. Sipariş yazılmadan önce fiyat, stok ve cari risk yeniden kontrol edilir. Bu PR gerçek fiyat listesi bağlama, cari limit hesabı, adres ve siparişe izin kararını açmaz.

[Logo stok kartı ve özel fiyat ayarları](https://polaris.logo.cloud/product/netsis-wings-entegre/b8c36603-d4bc-45ff-aae7-ed4f0e93ca5d) referanstır. /demo/dealer altındaki uçlar ve yanıtlar örneğe özgüdür; gerçek API sözleşmesi değildir.
