# NetOpenX for PHP · PHP ve Laravel entegrasyonu
## v0.2 mimari tasarımı

**Karar:** Diller arası bir monorepo. PHP çekirdeği
`sdk/php` altında `kefyusuf/netopenx-php`; Laravel entegrasyonu
`sdk/laravel` altında `kefyusuf/netopenx-laravel`. Adaptör çekirdeğe
Composer bağımlılığıyla bağlanır; kökte Composer paketi yoktur.

## Kullanıcı akışları

- **Laravel:** Composer ile kur → Laravel servis sağlayıcısı otomatik keşfedilir → uygulama çekirdeği servis kapsayıcısından alır → aynı istemciyle bağlantıyı kontrol eder ve kart okur.
- **PHP:** Web kökü dışında `integrations/netopenx` gibi ayrı bir çalışma klasörü oluştur → bağımlılıkları oraya kur → kendi PHP CLI sürümüyle çalıştır. Ana kodun `vendor` dizinini kullanmaz, dosyalarını yüklemez ve Laravel’e ihtiyaç duymaz.

## Repo

~~~text
netopenx-kit/
  contracts/                 Ortak okuma ve sipariş simülasyonu sözleşmeleri
  docs/                      Türkçe ve İngilizce ortak rehberler
  sdk/
    php/                     Bağımsız Composer paketi, PHP örnekleri ve simülatörler
    laravel/                 Ayrı Composer adaptörü, test uygulaması, sipariş örneği
    node/                    JavaScript/TypeScript paketi ve örnekleri
    go/                      Go istemcisi ve CLI
    ruby/                    Ruby sağlık ve stok örneği
    rust/                    Rust sağlık ve stok örneği
    conformance/             Ortak doğrulama ve sentetik kabul testleri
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
~~~

Sunucu yolları örnektir. Klasör proje dizininde de olabilir, ancak public web kökünün altında olmamalı; `config` ve `vendor` dizinleri HTTP üzerinden sunulmamalı. PHP 8.3+ CLI ayrı kurulabiliyorsa aynı makinede çalışır. Mümkün değilse modern PHP kullanan ayrı bir servis/makine gerekir. Yerel Docker varsa konteyner ayrı süreç için bir uygulama seçeneği; v0.2’de şart değil.

Örnek kullanım hedefi: `php bin/netopenx doctor` ve `php bin/netopenx item:show DEMO-SKU`. Laravel karşılıkları Artisan üzerinden sunulur. Bunlar tasarlanan komutlardır, henüz yayımlanmadı. Eski uygulama içinde yeni `vendor/autoload.php` yükleme veya siparişin HTTP isteği sırasında dış ERP’yi bekleme zorunluluğu yok.

## İlk teslim ve sınırlar

1. Gerçek Netsis’e bağlanmadan çekirdeği ve bağımsız yüklemeyi kur. Temiz, Laravel kurulu olmayan klasörde `doctor` ve örnek kart okuma; ayrı Laravel uygulamasında aynı fixture ile aynı tipli sonuç. Çekirdeğin kod taraması ve bağımsız Composer kurulumu Laravel bağımlılığı olmadığını göstermeli.
2. Mevcut sentetik sipariş demosunun testlerini koru.
3. Yalnız yetkili test kurulumunda gerçek okuma: servis erişimi, oturum, hedef firma/şube ve ürün/cari kartı ayrı doğrulanır. Var olan salt-okunur MSSQL akışı dokunulmadan bırakılır; ilk karşılaştırma kontrollü ve alan bazında yapılır.
4. Gerçek sipariş gönderme ancak belge türü, zorunlu alanlar ve dış sipariş referansıyla ERP’de mutabakat kanıtlandıktan sonra ayrı kapsam olarak açılır. Gerçek yazma v0.2’nin şartı değildir.

Türkçe README önce, İngilizce README’ye ilk satırda bağlantı. İki rehber aynı örnek ve komutları kullanır. “Mock üzerinde geçti” ve “gerçek Netsis test firmasında doğrulandı” ayrı ifade edilir.

Kaynaklar: [Logo NetOpenX REST Kütüphanesi](https://polaris.logo.cloud/product/netsis-uyarlama-araclari/803cd896-76fe-4472-9cc8-88f3ad12e44b) · [Laravel paket geliştirme](https://laravel.com/docs/13.x/packages).
