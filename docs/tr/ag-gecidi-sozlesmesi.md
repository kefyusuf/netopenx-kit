# Dil bağımsız NetOpenX köprüsü: M0

[İngilizce](../en/gateway-contract.md) · [Mimari karar](../adr/0001-language-neutral-gateway.md)

Bu taslak Logo Netsis REST API'si değil, bizim istemcilerimizin kullanacağı
köprü API'sidir. M0'da çalışan HTTP sunucusu ve yeni SDK yok. Mevcut PHP ve
Laravel demosu aynı komutlarla çalışmaya devam eder.

- GET /v1/health: Köprünün kendi sağlığı. ERP'nin erişilebilirliğini göstermez.
- GET /v1/catalog/items/{sku}/warehouses/{warehouse}/stock: Bayi kapsamında
  tek ürün ve tek depo için stok. Firma/şube/bayi, sunucunun doğruladığı
  kimlikten gelir. İstemci bu alanları seçemez. Erişilemeyen ve bulunamayan
  kayıt aynı 404 yanıtını alır; stok doğrulanamazsa 503 gelir.
- Doğrulanmış sıfır stok 200 ve "0.000" döner. Miktar üç basamaklı ondalık
  metindir; SDK'lar sonucu float'a çevirmeden korumalıdır.

[OpenAPI sözleşmesi](../../contracts/v1/openapi.json) ve
[beş sentetik örnek](../../contracts/v1/examples.json) birlikte sürümlenir.
Python ortamında tests/contract/requirements.txt bağımlılıklarını kurup
proje kökünde python tests/contract/verify.py çalıştırın. Bu kontrol örnekleri
ve olumsuz şema vakalarını doğrular. HTTP yetkilendirme, gerçek zamanlı stok
ve Netsis uyumluluğu test edilmiş sayılmaz.
