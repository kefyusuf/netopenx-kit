# Bayi paneli / Dealer panel

**Tarihsel geliştirme notu / Historical implementation notes.** Eski test yolları geçerli değildir. Güncel kurulum için [demo rehberine](tr/demo-kabul.md) bak.

Üç artımlı dilim: (1) sipariş listesi/detay ve onay filtresi, (2) cari ekstre ve açık vadeli evrak, (3) net ürün sıralaması. Hepsi salt okunur sentetik veriyle çalışır.
Three increments: order list/detail and approval filter, account statement and open future-due documents, net product ranking.

- `DemoDealerPanel`: doğrulanmış sunucu oturumundan gelen demo öznesine göre kapsam. İstemci cari/firma/şube seçemez.
- `DemoPanelData`: iki ayrı bayiye ait sabit örnek veri; üretim veya mevcut sipariş yazma simülatörünün okuma modeli değildir.
- `ReadCommands`: bağımsız PHP ve Laravel için ortak JSON ve çıkış kodları.
- `tests/panel-*.php`: iki giriş noktasında aynı kontrat; yanlış bayi, geçersiz tarih, sıfır/kapalı belgeler ve iade örnekleri.

Gerçek doğrulama: Netsis test firmasında sipariş durum eşlemesi, cari ekstre ve açık tutarlar referans Netsis ekranıyla karşılaştırılmalı. Kaynak eksikse boş/sıfır varsayılmaz.
