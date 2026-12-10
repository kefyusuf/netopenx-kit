# Node.js bayi paneli demosu

[English](README.en.md) · [Node.js SDK hızlı başlangıç](../../README.tr.md)

Aynı ürünün depo stokunu, iki miktardaki **birim fiyatını** ve
salt okunur bayi siparişlerini tek ekranda gösterir. Ön yüzde framework veya tarayıcı JavaScript'i yoktur.
Node.js sunucusu ortak SDK ile yerel sahte servisten veri alıp HTML üretir.

## Docker ile hızlı başlangıç

Repo kökünde `docker compose up --build` çalıştırıp
`http://127.0.0.1:8780` adresini açın. Docker Engine 28+ ve Compose eklentisi
gerekir; makineye ayrıca PHP veya Node.js kurmanız gerekmez. Yalnızca salt
okunur panel yerel adrese açılır. Limit ön kontrolü ve sipariş yazma
simülatörü kapalıdır. Durdurmak için `docker compose down` çalıştırın.

8780 portu boşsa gerçek container testi:
`bash sdk/node/tests/docker-smoke.sh`.
[Docker yerel port eşlemesi](https://docs.docker.com/engine/network/port-publishing/).

## Çalıştır

Node.js 24+ ve PHP 8.3+ CLI gerekir; npm veya Composer kurulumu gerekmez.
Repo kökünde iki terminal açın. Bu komutlar PowerShell ve Bash'te aynıdır.

Terminal 1:

~~~sh
php -S 127.0.0.1:8747 -t sdk/php/services/gateway/public sdk/php/services/gateway/router.php
~~~

Terminal 2:

~~~sh
node sdk/node/examples/dealer-panel/server.mjs
~~~

Tarayıcıda **http://127.0.0.1:8780** adresini açın. İki sunucu da yerel
adreste dinler. Port çakışırsa panel için `NETOPENX_PANEL_PORT` ayarlanabilir.
Sahte servis farklı bir porttaysa `NETOPENX_GATEWAY_URL` ile
`http://127.0.0.1:<port>` verin. Ekranı kapatmak için iki terminalde de
Ctrl+C kullanın.

## Beklenen sonuç

- Ürün: DEMO-SKU, barkod 0123456789012 ve W1 deposunda **0.000** stok.
- 9 adet: **1.200,00 TL** birim fiyat; 10 adet: **1.100,00 TL** birim fiyat.
  İki fiyat da KDV hariç. Bunlar ayrı fiyat teklifleri; stok ayırmaz ve
  sipariş onayı vermez.
- 1–10 Aralık 2026 demo döneminde **B2B-A-002** ve **B2B-A-001** görünür.
  Onay bekleyenler bölümünde yalnızca B2B-A-002 vardır. Portal onayı,
  ERP onayı ve teslimat ayrı sütunlardır.
- Sipariş kaynağı doğrulanamazsa panel 503 döndürür ve siparişleri boş liste
  olarak göstermez. Doğrulanmış katalog verisini göstermeye devam eder.
  URL ile bayi değiştirilemez; sunucu tek bir sahte bayi kullanır.

Bu örnek canlı Netsis, gerçek bayi girişi, sipariş yazma veya gerçek limit kontrolü
kullanmaz. Geçmiş siparişler yazma demosunun kayıtlarına bağlı değildir.
[PHP/Laravel bayi paneli ve finans örnekleri](../../../../docs/tr/bayi-paneli.md)

HTTP testi (Python 3, ek Python paketi gerekmez):

~~~sh
python sdk/conformance/node_panel_e2e.py
~~~

## Cari ve ürün özetleri

Aynı dönemin TRY ekstresi 9.500,00 TL kapanış bakiyesi verir. 6.000,00 TL
açık toplam ayrı hesaplanır; vadesi bugün olan evrak dahil değildir.
Ürün sıralamasında DEMO-SKU için 9,500 adet, iadeler düşüldükten sonraki
net miktardır. Cari veri okunamazsa panel doğrulanmış sipariş ve katalog
bilgilerini korur. Ek test: `python sdk/conformance/dealer_insights_e2e.py`.

## Bayi profili ve limit ön kontrolü (isteğe bağlı)

PHP cURL uzantısı gerekir. Üçüncü terminalde, repo kökünden
`php -S 127.0.0.1:8746 sdk/php/tests/mock-router.php` komutuyla ayrı yerel risk
simülatörünü başlatın. Yazma simülatörü bu kullanımda kapalıdır:
`NETOPENX_MOCK_ORDER_DB` tanımlamayın.

Ağ geçidini çalıştıran terminalde, yeniden başlatmadan önce:

- PowerShell: `$env:NETOPENX_PREVIEW_FIXTURE_URL = 'http://127.0.0.1:8746'`
- Bash/WSL: `export NETOPENX_PREVIEW_FIXTURE_URL=http://127.0.0.1:8746`

Panelde **Bayi profili ve limit ön kontrolü** bağlantısını açın. Üç adet
4.320,00 TL ile 6.000,00 TL limit içinde; beş adet 7.200,00 TL ile limit
dışındadır. Bu ekran katalog sayfasından ayrı sahte veri kullanır. Sonuç
uygun olsa bile sipariş yazma yetkisi vermez. Ayar yoksa katalog paneli
çalışır, ön kontrol ekranı kaynağın doğrulanamadığını gösterir.

HTTP testi: `python sdk/conformance/dealer_credit_e2e.py`.
