# Tarihsel Laravel v0.1 · Sipariş aktarımı

**Arşiv örneği.** Yeni kurulumlar için [güncel Laravel SDK demosunu](../../README.md#ortak-sentetik-demo) kullan. Bu klasör ayrı bir uygulamadır: burada `netsis:demo` sipariş dosyası, güncel SDK’da işlem adı alır. Komutları birbirinin yerine kullanma.

**Historical example.** For a new setup, start with the [current Laravel SDK guide](../../README.md#english).

Bir müşteri siparişini Laravel’den HTTP ile sahte ERP’ye iletin. Sonra aynı siparişi yeniden gönderin veya ERP kaydı oluşturduğu hâlde yanıt zamanında gelmediğinde ne olduğunu görün.

**v0.1.0 bir eğitim demosudur.** Netsis kurulumunuz, lisansınız veya MSSQL bağlantınız gerekmez. Gerçek Netsis’e bağlanmaz; gerçek Netsis uyumluluğu test edilmemiştir. Logo Yazılım ile bağlantılı resmî bir proje değildir.

## 5 dakikada başla

PHP 8.3+, Composer 2, PDO SQLite ve cURL gereklidir; Composer ayrıca Laravel’in gerektirdiği uzantıları kontrol eder. Windows’ta WSL2 kullanabilirsiniz. Komutları açtığınız proje klasöründen çalıştırın.

Terminal 1:

~~~bash
composer install
php -S 127.0.0.1:8745 -t mock mock/router.php
~~~

Terminal 2:

~~~bash
php artisan netsis:demo
php artisan netsis:demo
~~~

İlk komut boş veritabanında {"status":"sent","document":"MOCK-1"} döndürür. İkinci komut aynı belge numarasıyla "replayed" döndürür ve yeni sipariş göndermez.

### Kaydedildi ama yanıt gelmedi

~~~bash
php artisan netsis:demo fixtures/order-lost-response.json --scenario=lost-response
php artisan netsis:demo fixtures/order-lost-response.json
php artisan netsis:reconcile SHOP-1002
~~~

İlk komut sırasında sahte ERP siparişi kaydeder ve yanıtı geciktirir. İlk iki komut "unknown" ve çıkış kodu 3 verir; ikinci komut yeni yazma isteği göndermez. Son komut yalnızca okuma yapar ve aynı siparişin kaydını bulduğunda "reconciled" döndürür. Bu akıştaki komutları, uç durumları görmek için ayrı ayrı çalıştırın.

Eşleşen kayıt yoksa belirsizlik sürer. "Bulunamadı" yanıtı bile güvenli yeniden gönderim izni sayılmaz.

## Ne nereye kaydediliyor?

- Uygulama: storage/transfers.sqlite. İçerik özeti, aktarım durumu ve belge numarası.
- Sahte ERP: storage/mock.sqlite. Oluşturulan belge ve gönderim isteği sayacı. Veritabanları birbirinden bağımsızdır.
- Ayrı denemeler için NETSIS_DEMO_DB ve NETSIS_MOCK_DB ile iki yeni SQLite dosyası seçilebilir. NETSIS_MOCK_URL yalnızca 127.0.0.1 üzerinde başka bir demo portuna geçmek içindir. İki terminalde portlar eşleşmelidir.
- Bir sipariş numarası için uygulama, SQLite benzersiz anahtarı ile tek gönderim hakkı ayırır. Aynı numara ve aynı içerik mevcut sonucu döndürür; aynı numara ve farklı içerik "conflict" verir. Reddedilen kayıtlar da saklanır. Bir işletme sürecinde düzeltme ve tekrar gönderim ayrı bir tasarım kararıdır; demo otomatik izin vermez.
- Çıkış kodları: 0 başarı, 2 doğrulama/çakışma/yerel kayıt yok, 3 belirsiz, 4 sipariş isteği gönderilmedi (ör. sahte servise ulaşılamadı).
- Fiyatlar kuruş cinsinden tam sayıdır. Demo cari: C-DEMO. Örnek ürünler: SKU-DEMO-1, SKU-DEMO-2. Bunlar gerçek ürün/cari kayıtları değildir.

## Test

~~~bash
composer test
~~~

Testler geçici SQLite dosyaları ve rastgele yerel portta gerçek HTTP istekleri kullanır. Demo sunucusunu önceden başlatmak gerekmez. Normal gönderim, tekrar, içerik çakışması, cari ve ürün eşleşme hatası, kaydedilip yanıtı kaybolan sipariş, uzakta kayıt bulunamaması ve eşzamanlı gönderimler denetlenir.

## Netsis dokümanına nasıl bağlanıyor?

[Logo NetOpenX REST Help Page](https://docs.logo.com.tr/public/nua/files/2326566/2326635/1/1466578022207/NetOpenXRestHelpPage.pdf#page=7), ItemSlips belge uçlarını ve model keşfini anlatır. [Logo Flow entegrasyon rehberi](https://polaris.logo.cloud/product/logo-flow/02511c07-fc7d-40c6-b072-dea475f5374c) müşteri siparişi belge türünü ayrıca gösterir.

Demo, HTTP üzerinden belirteç alıp ItemSlips’e benzer bir istek yapma fikrini gösterir. POST gövdesi, mock_demo yetki türü, sahte belirteç, yanıt alanları ve /demo/orders sorgusu **bu repoya özgü simülasyondur**. Gerçek servis için paket/sürüm ve lisans, firma/şube yetkisi, veri sözleşmesi ve müşteriye ait dış sipariş referansının nasıl saklanıp sorgulanacağı bir test şirketinde ayrı ayrı doğrulanmalıdır. Aynı referansa dayalı mutabakat kanıtlanana kadar ağ hatasında belge yazımını otomatik tekrarlamayın.

Sınır: Tek mağaza/tek demo firma, düz sipariş satırları. Fatura, stok senkronu, kuyruk altyapısı ve üretim bağlantısı kapsam dışıdır.
