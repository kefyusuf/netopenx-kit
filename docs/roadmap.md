# Bayi entegrasyonu yol haritası / Dealer integration roadmap

Bu repo için ilk PR, sahte ERP ile doğrulanmış alfayı içeri alır. Aşağıdaki işlevler henüz uygulanmış veya gerçek Netsis üzerinde doğrulanmış değildir.

| Aşama | Teslim ve kabul koşulu |
|---|---|
| 1. Katalog ve depo bazlı stok | Ürün kartı, özellik ve birimi; depo bazında miktar ve gözlem zamanı. Bilinmeyen/erişilemeyen miktar sıfıra dönüşmez. Bilinen bir stok kodu için salt-okunur MSSQL ve REST kaynakları kontrollü karşılaştırılır. |
| 2. Bayi ve fiyat | Yetkili bayi → cari eşlemesi; başka bayinin bilgilerine erişim yok. Cari bağlamda geçerli fiyat, para birimi, birim, vergi ve kademeler görünür. Sunucu, kullanıcıdan gelen fiyatı otorite olarak kabul etmez. |
| 3. Cari risk | Fiyat, stok ve risk onay anında yeniden gözlemlenir. Yapılandırılmış sonuç: izin, ret, onay bekliyor veya veri belirsiz. İki eşzamanlı siparişin aynı kullanılabilir limiti tüketmesi engellenmeden canlı otomatik onay yok. |
| 4. Sipariş yazma ve mutabakat | ERP test firmasında belge türü, zorunlu alanlar ve dış referansla belgeyi bulma doğrulanır. Tekrar gelen sipariş ikinci belgeyi açmaz; zaman aşımı otomatik yeniden yazmaya dönüşmez. |
| 5. Bağımsız kurulum | Laravel ve ayrı PHP klasörü aynı iş kurallarını kullanır. Eski PHP yalnızca sürümlü JSON üretir; aktarım süreci veriyi doğrular ve sonucu ayrı kaydeder. Gerçek ERP uyumluluğu test edilen ürün ve sürümle sınırlı raporlanır. |

Türkçe ve İngilizce kullanım rehberleri aynı örneklerden beslenir. Gerçek müşteri kodu, verisi, ağ adresi ve sırlar repoya alınmaz. Resmî API referansı: [NetOpenX REST Kütüphane](https://polaris.logo.cloud/product/netsis-uyarlama-araclari/803cd896-76fe-4472-9cc8-88f3ad12e44b).

## English summary

The baseline is simulated. Next: catalog and warehouse availability, dealer-scoped accounts and pricing, effective credit decisions, order writes with reconciliation, then the independent legacy bridge. Every milestone distinguishes simulated evidence from verified behavior on a named Netsis test installation.
