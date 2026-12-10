# NetOpenX for PHP · Laravel ve eski PHP entegrasyonu
## v0.2 mimari tasarımı

**Karar:** Tek repo, tek Composer paketi, iki bağımsız giriş noktası. Önerilen paket adı `kefyusuf/netopenx-php`. Laravel desteği bu paketin isteğe bağlı uyarlayıcısıdır. Daha önce tasarlanan Laravel-only yapı bu kararla değişir; yerel sipariş demosu korunur.

## Kullanıcı akışları

- **Laravel:** Composer ile kur → Laravel servis sağlayıcısı otomatik keşfedilir → uygulama çekirdeği servis kapsayıcısından alır → aynı istemciyle bağlantıyı kontrol eder ve kart okur.
- **Eski PHP:** Web kökü dışında `integrations/netopenx` gibi ayrı bir çalışma klasörü oluştur → bağımlılıkları oraya kur → kendi PHP CLI sürümüyle çalıştır. Ana kodun `vendor` dizinini kullanmaz, dosyalarını yüklemez ve Laravel’e ihtiyaç duymaz.
- **Dosyayla bağlantı gereken eski PHP:** Eski uygulama yalnızca sürümlü JSON üretir. Ayrı süreç dosyayı doğrular ve işlemi yürütür. Ana uygulama kendi PHP sürümünü yükseltmek zorunda kalmaz; entegrasyon kodu ise kendi desteklenen PHP sürümünde çalışır.

## Repo

~~~text
netopenx-php/
  composer.json              PHP çekirdeği ve paket otomatik keşif bilgisi
  README.md                  Türkçe ilk kullanım
  README.en.md               English quickstart
  src/
    Client.php               Laravel bilmeyen istemci
    Http/                    Bağlantı, zaman aşımı ve yanıt işleme
    Auth/                    Doğrulanmış NetOpenX oturum sözleşmesi
    Api/                     Public, Items ve ARPs
    Data/                    Tipli veri nesneleri
    Exceptions/              Ayrık hata türleri
    Laravel/                 Service Provider, config ve Artisan bağlantısı
  config/netopenx.php        İsteğe bağlı Laravel ayarları
  examples/
    standalone/              Kendi composer.json, kilit dosyası, CLI ve ayarları
    order-transfer/          v0.1 sahte ERP + test edilmiş aktarım demosu
  tests/                     Çekirdek, bağımsız kurulum, Laravel kurulumu
  docs/
    tr/                      Bağımsız kurulum, Laravel, geçiş ve sorun giderme
    en/                      Aynı içerik, İngilizce
    compatibility.md         Tek ortak doğrulama matrisi
    sources.md
~~~

Çekirdekte Laravel, `Illuminate`, ORM, MSSQL ve SQLite zorunlu bağımlılığı yok. Çekirdeğin ağ istemcisi PHP/cURL veya Laravel gerektirmeyen bir HTTP istemcisi üzerinden çalışır; ilk geliştirme adımında biri seçilir. Laravel sınıfları yalnızca Laravel içinde yüklenir. Paket kurulduğunda ağ çağrısı, veritabanı yazısı veya arka plan işi başlatılmaz. SQLite ve mock API yalnızca sipariş örneğinde kalır.

## Hedef sunucuda bağımsız klasör

~~~text
/srv/integrations/netopenx/
  bin/netopenx
  composer.json
  composer.lock
  vendor/
  config/                    ERP ayarları sürece özel, web’den erişilemez
  var/inbox/
  var/processing/
  var/results/
~~~

Sunucu yolları örnektir. Klasör proje dizininde de olabilir, ancak public web kökünün altında olmamalı; `config`, `vendor`, kuyruk ve sonuç dosyaları HTTP üzerinden sunulmamalı. PHP 8.3+ CLI ayrı kurulabiliyorsa aynı makinede çalışır. Mümkün değilse modern PHP kullanan ayrı bir servis/makine gerekir. Yerel Docker varsa konteyner ayrı süreç için bir uygulama seçeneği; v0.2’de şart değil.

Örnek kullanım hedefi: `php bin/netopenx doctor` ve `php bin/netopenx item:show DEMO-SKU`. Laravel karşılıkları Artisan üzerinden sunulur. Bunlar tasarlanan komutlardır, henüz yayımlanmadı. Eski uygulama içinde yeni `vendor/autoload.php` yükleme veya siparişin HTTP isteği sırasında dış ERP’yi bekleme zorunluluğu yok.

## Dosya köprüsü: önce yerel ve asenkron

1. Eski PHP, sadece iş için gerekli alanları ve dış sipariş referansını JSON’a yazar. `schema_version` ve kaynağı belirten anahtar bulunur. Aynı dosya sistemi üzerinde geçici dosyadan tamamlanmış dosyaya atomik yeniden adlandırma yapılır; ayrık süreç yarım dosya okumaz. Ana uygulama Netsis şifresini, URL’sini veya token’ını kuyruk dosyasına koymaz.
2. Cron ile tetiklenen ayrı CLI, bekleyen işi tek kez sahiplenir (aynı dosya sistemi üzerinde isim değişimi ve aktarım defterinde benzersiz anahtar). Girdi şeması, boyut ve iş tipi sınırlanır. Dosyadan çalıştırılacak komut, ERP adresi ya da ham SQL alınmaz.
3. Ayrı süreç sonuç dosyasına dış referans, durum, hata kodu ve varsa belge numarasını yazar. `accepted` sadece kuyruğa alındı demektir; ERP başarısı değildir. Kullanıcı raporlarında `sent`, `rejected` ve `unknown` ayrılır. İki farklı ortamın kayıtları kaynağı ve ERP bağlantısı ile ayrılır; sahte servis verisi gerçek işlerle paylaşılmaz.
4. Siparişi kaydetme ve kuyruğa bırakma atomik bir işlem değildir. Kök uygulama işlem içinde outbox oluşturabiliyorsa onu kullan; değiştirmek riskliyse bir sonraki iterasyonda aktarılmamış siparişleri salt-okunur tarayıp sabit referansla eksikleri tamamla. Bu ikinci yol v0.2’de canlı sipariş teslim garantisi değildir.
5. Belirsiz yazmada otomatik tekrar yok. Yarım kalan iş sırf bekledi diye yeniden gönderilmez; belge, doğrulanmış referansla eşleştirilir ya da operatör incelemesine kalır. Dosya köprüsü sipariş yazma için ancak önce mock üzerinde gösterilir.

Aynı makinede özel dizin ve yazma/okuma izinleri yeterliyse dosya yöntemi en az değişikliktir. Birden fazla sunucu veya anlık cevap gereksinimi gerçekten varsa kimlik doğrulamalı yerel HTTP servisi sonraki seçenek. Eski uygulamadan komut satırı argümanları birleştirerek shell çağrısı, genel web endpoint’i ya da ERP veritabanına doğrudan yazma bu tasarımda yok.

## İlk teslim ve sınırlar

1. Gerçek Netsis’e bağlanmadan çekirdeği ve bağımsız yüklemeyi kur. Temiz, Laravel kurulu olmayan klasörde `doctor` ve örnek kart okuma; ayrı Laravel uygulamasında aynı fixture ile aynı tipli sonuç. Çekirdeğin kod taraması ve bağımsız Composer kurulumu Laravel bağımlılığı olmadığını göstermeli.
2. Mevcut sipariş demosunun 7 senaryosunu koru. Dosya köprüsünün minimum örneğinde yarım dosyayı atlama, bozuk şema, çift dosya/iş, belirsiz sonuç ve otomatik yeniden gönderim olmaması doğrulanır.
3. Yalnız yetkili test kurulumunda gerçek okuma: servis erişimi, oturum, hedef firma/şube ve ürün/cari kartı ayrı doğrulanır. Var olan salt-okunur MSSQL akışı dokunulmadan bırakılır; ilk karşılaştırma kontrollü ve alan bazında yapılır.
4. Gerçek sipariş gönderme ancak belge türü, zorunlu alanlar ve dış sipariş referansıyla ERP’de mutabakat kanıtlandıktan sonra ayrı kapsam olarak açılır. Gerçek yazma v0.2’nin şartı değildir.

Türkçe README önce, İngilizce README’ye ilk satırda bağlantı. İki rehber aynı örnek ve komutları kullanır. “Mock üzerinde geçti” ve “gerçek Netsis test firmasında doğrulandı” ayrı ifade edilir.

Kaynaklar: [Logo NetOpenX REST Kütüphanesi](https://polaris.logo.cloud/product/netsis-uyarlama-araclari/803cd896-76fe-4472-9cc8-88f3ad12e44b) · [Laravel paket geliştirme](https://laravel.com/docs/13.x/packages).
