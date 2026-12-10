# Laravel sentetik bayi demosu

Repo kökünden örnek uygulamanın bağımlılıklarını kur, sonra ortak senaryoyu
Artisan üzerinden çalıştır:

~~~sh
composer install --working-dir=sdk/laravel/test-app
python sdk/conformance/demo_parity.py laravel --show-results
~~~

Ortak çalıştırıcı fixture servislerini başlatır ve `php sdk/laravel/test-app/artisan netsis:demo`
komutunu kullanır. [Laravel hızlı başlangıcı](../../README.md) tek bir işlem
çalıştırmak için komutları ve ayrı okuma/yazma ayarlarını açıklar.

## English

From the repository root, install the sample app and run the two commands
above. The runner starts its own disposable fixtures and runs each case
through `netsis:demo`. See the [Laravel quickstart](../../README.md#english)
for individual commands and configuration.
