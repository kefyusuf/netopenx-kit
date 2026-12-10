# Bayi entegrasyonu yol haritası / Dealer integration roadmap

Aşağıdaki aşamaların sentetik senaryoları taslak PR’larda bulunur. Müşterinin Netsis ürününde/sürümünde henüz gerçek REST doğrulaması yapılmadı.

| Aşama | Teslim ve kabul koşulu |
|---|---|
| 1. Katalog ve depo bazlı stok | Ürün kartı, özellik ve birimi; depo bazında miktar ve gözlem zamanı. Bilinmeyen/erişilemeyen miktar sıfıra dönüşmez. Bilinen bir stok kodu için salt-okunur MSSQL ve REST kaynakları kontrollü karşılaştırılır. |
| 2. Bayi ve fiyat | Yetkili bayi → cari eşlemesi; başka bayinin bilgilerine erişim yok. Cari bağlamda geçerli fiyat, para birimi, birim, vergi ve kademeler görünür. Sunucu, kullanıcıdan gelen fiyatı otorite olarak kabul etmez. |
| 3. Cari risk | Fiyat, stok ve risk onay anında yeniden gözlemlenir. Yapılandırılmış sonuç: izin, ret, onay bekliyor veya veri belirsiz. İki eşzamanlı siparişin aynı kullanılabilir limiti tüketmesi engellenmeden canlı otomatik onay yok. |
| 4. Sipariş yazma ve mutabakat | ERP test firmasında belge türü, zorunlu alanlar ve dış referansla belgeyi bulma doğrulanır. Tekrar gelen sipariş ikinci belgeyi açmaz; zaman aşımı otomatik yeniden yazmaya dönüşmez. |
| 5. Bağımsız kurulum | Laravel ve ayrı PHP klasörü aynı iş kurallarını kullanır. Eski PHP yalnızca sürümlü JSON üretir; aktarım süreci veriyi doğrular ve sonucu ayrı kaydeder. Gerçek ERP uyumluluğu test edilen ürün ve sürümle sınırlı raporlanır. |
| 6. Bayi paneli | [Sipariş listesi ve detay, onay bekleyenler, cari ekstre, açık vadeli evrak ve ürün sıralaması](tr/bayi-paneli.md). Sentetik geçmiş okuma verisi yazma simülatöründen ayrıdır. |

Türkçe ve İngilizce kullanım rehberleri aynı örneklerden beslenir. Gerçek müşteri kodu, verisi, ağ adresi ve sırlar repoya alınmaz. Resmî API referansı: [NetOpenX REST Kütüphane](https://polaris.logo.cloud/product/netsis-uyarlama-araclari/803cd896-76fe-4472-9cc8-88f3ad12e44b).

## English summary

The draft stack includes the simulated baseline, catalog, dealer pricing and credit, order submission and reconciliation, legacy bridge, and the [five dealer panel reads](en/dealer-panel.md). No production NetOpenX behavior has been verified.
