# Sipariş ön kontrolü: stok, fiyat ve cari risk

Yerel sahte ERP’de tek bir sipariş satırı, tam adet ve TRY için salt-okunur kontrol. Gerçek sipariş yazmaz, stok ya da limit ayırmaz. Çıktıda write_authorized her karar için false kalır; eligible, sipariş kabul edildi anlamına gelmez.

Sahte HTTP servisini README’deki gibi başlattıktan ve bağımlılıkları kurduktan sonra:

~~~bash
NETOPENX_DEMO_SUBJECT=MEMBER-A php sdk/php/examples/standalone/bin/netopenx order:preview DEMO-SKU 3 W1
NETOPENX_DEMO_SUBJECT=MEMBER-A php sdk/laravel/test-app/artisan netsis:order:preview DEMO-SKU 5 W1
NETOPENX_DEMO_SUBJECT=MEMBER-B php sdk/laravel/test-app/artisan netsis:order:preview DEMO-SKU 3 W1
~~~

- A bayisinde kalan örnek limit 6.000 TL. Üç adet 4.320 TL brüt: eligible. Beş adet 7.200 TL brüt: denied. Limit ile tutar tam eşitse demo uygun sayar.
- B bayisinde aynı örnek sepet limit üstünde: review_required. Bu, bir onay isteğinin oluşturulduğu veya ERP'nin belge kabul ettiği anlamına gelmez.
- Eski, hatalı veya erişilemeyen stok/fiyat/risk verisi: indeterminate ve neden kodu. Güncel stok yetersiz veya bayi pasif: denied. Başkasına ait risk cevabı tutar veya limit olarak gösterilmez.
- Örnek limit hesabı: limit − kullanım − bu örneğin ayrı bekleyen tutarı. Gerçekte bekleyen kalemin kullanıma zaten dahil olup olmadığı doğrulanmalıdır. Aynı kalemi iki kez düşmeyin. Risk anı UTC, örnekte azami yaş 30 saniyedir.
- Brüt tutar sunucunun birim fiyatından hesaplanır. Örnek tek satır için KDV, gerekiyorsa tam kuruşa yarım yukarı yuvarlanır; bu kural Netsis’in üretim hesaplama kuralı olarak kabul edilmemelidir.
- Çıkış kodları: 0 ön kontrol uygun; 2 ret/manuel inceleme/girdi hatası; 3 güvenilir karar için gerekli bilgi yok.

İki ayrı ön kontrol aynı anda “uygun” dönebilir. Farklı satış kanallarında çift limit harcanmasını önlemek, gerçek ERP’nin kayıt anındaki kontrolü veya tüm kanalları kapsayan atomik rezervasyon ile ayrıca kanıtlanmalı. Bir belge kaydedilirken tutarı, fiyatı ve riski yeniden doğrulamak gerekir. Bu PR bu yetkiyi vermiyor.

[Logo — Cari Risk Girişi](https://polaris.logo.cloud/product/netsis-3-standard/bb815427-0696-4c33-a9dd-f2b7c09641a1) ve [Risk Onay Sistemi](https://polaris.logo.cloud/product/netsis-3-standard/18f74294-0468-43eb-abb2-5d99f0b4f877) referanstır. Demo /demo/dealer/risk adresi gerçek NetOpenX ucu değildir.
