import { readFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { GatewayClient } from '../../sdk/node/index.js';

const portText = process.env.NETOPENX_PANEL_PORT ?? '8780';
if (!/^[1-9][0-9]{0,4}$/.test(portText) || Number(portText) > 65535) {
  console.error('NETOPENX_PANEL_PORT must be a TCP port from 1 to 65535.');
  process.exit(1);
}

const panelPort = Number(portText);
let gateway;
try {
  // A fixed synthetic identity. This example is not a multi-tenant login system.
  gateway = new GatewayClient(process.env.NETOPENX_GATEWAY_URL ?? 'http://127.0.0.1:8747', 'demo-a');
} catch {
  console.error('NETOPENX_GATEWAY_URL must be http://127.0.0.1:<port>.');
  process.exit(1);
}

const css = readFileSync(new URL('./panel.css', import.meta.url), 'utf8');
const wholeLira = new Intl.NumberFormat('tr-TR');
const sku = 'DEMO-SKU';
const warehouse = 'W1';
const amounts = [9, 10];
const orderPeriod = ['2026-12-01', '2026-12-10'];
const approvalLabels = {
  pending: 'Onay bekliyor', approved: 'Onaylandı', rejected: 'Reddedildi',
  not_submitted: 'ERP’ye gönderilmedi',
};
const fulfillmentLabels = {
  not_started: 'Başlamadı', partial: 'Kısmi teslim', delivered: 'Teslim edildi',
};

function escape(value) {
  return String(value).replace(/[&<>"']/g, (char) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
  })[char]);
}

function formatPrice(quote) {
  // This fixture is TRY-only; preserve exact kuruş rather than casting to Number.
  if (quote.currency !== 'TRY') throw new Error('unexpected currency');
  return exactDecimal(quote.unit_price_minor, 2) + ' TL';
}

function exactDecimal(value, scale) {
  const number = BigInt(value);
  const magnitude = number < 0n ? -number : number;
  const base = 10n ** BigInt(scale);
  return (number < 0n ? '-' : '') + wholeLira.format(magnitude / base) + ',' +
    (magnitude % base).toString().padStart(scale, '0');
}

function page(content) {
  return `<!doctype html>
<html lang="tr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Bayi paneli | NetOpenX Kit</title>
  <link rel="stylesheet" href="/panel.css">
</head>
<body>
<main>
  <header>
    <p class="eyebrow">NETOPENX KIT / YEREL DEMO</p>
    <h1>Bayi paneli</h1>
    <p>Fiyat kademeleri, depo stoku ve sipariş durumu.</p>
    <nav aria-label="Demo gezinme"><a href="/">Bayi paneli</a> · <a href="/risk">Bayi profili ve limit ön kontrolü</a></nav>
  </header>
  ${content}
  <footer>Sahte veriler kullanılır. Bu ekran sipariş veya fiyat onayı vermez.</footer>
</main>
</body>
</html>`;
}

function render(product, stock, quotes) {
  const rows = quotes.map((quote) => `<tr>
    <th scope="row">${quote.quantity} adet</th>
    <td>${formatPrice(quote)}</td>
    <td>${quote.min_quantity} adet</td>
    <td>${quote.vat_included ? 'KDV dahil' : 'KDV hariç'}</td>
  </tr>`).join('\n');
  return `<section class="card" aria-labelledby="product">
    <h2 id="product">${escape(product.name)}</h2>
    <dl>
      <div><dt>Ürün kodu</dt><dd>${escape(product.sku)}</dd></div>
      <div><dt>Barkod</dt><dd>${escape(product.barcode ?? 'Tanımlı değil')}</dd></div>
      <div><dt>Depo • ${escape(stock.warehouse)}</dt><dd>${escape(stock.available_quantity)}</dd></div>
    </dl>
  </section>
  <section class="card" aria-labelledby="prices">
    <h2 id="prices">Fiyat kademeleri</h2>
    <table>
      <caption>Demo bayi için adet başına fiyat</caption>
      <thead><tr><th scope="col">Miktar</th><th scope="col">Birim fiyat</th><th scope="col">Kademe alt sınırı</th><th scope="col">Vergi</th></tr></thead>
      <tbody>${rows}</tbody>
    </table>
  </section>`;
}

function orderSection(id, title, rows, emptyMessage) {
  const body = rows.map((row) => `<tr>
    <th scope="row">${escape(row.reference)}</th>
    <td><time datetime="${escape(row.date)}">${escape(row.date)}</time></td>
    <td>${approvalLabels[row.portal_approval]}</td>
    <td>${approvalLabels[row.erp_approval]}</td>
    <td>${fulfillmentLabels[row.fulfillment]}</td>
  </tr>`).join('\n');
  return `<section class="card" aria-labelledby="${id}">
    <h2 id="${id}">${title}</h2>
    <p>Demo dönemi: 1–10 Aralık 2026 (iki tarih de dahil).</p>
    ${rows.length ? `<div class="table-scroll" role="region" aria-label="${title}" tabindex="0"><table>
      <thead><tr><th scope="col">Sipariş</th><th scope="col">Tarih</th><th scope="col">Portal onayı</th><th scope="col">ERP onayı</th><th scope="col">Teslimat</th></tr></thead>
      <tbody>${body}</tbody>
    </table></div>` : `<p>${emptyMessage}</p>`}
  </section>`;
}

function renderOrders(orders) {
  return orderSection('orders', 'Bayi siparişleri', orders, 'Bu dönemde bayi siparişi yok.') +
    orderSection('pending-orders', 'Onay bekleyen siparişler',
      orders.filter((row) => row.portal_approval === 'pending'), 'Onay bekleyen sipariş yok.');
}

function tableSection(id, title, columns, rows, empty, note = '') {
  const header = columns.map((label) => '<th scope="col">' + escape(label) + '</th>').join('');
  const body = rows.map(([label, ...values]) => '<tr><th scope="row">' + escape(label) + '</th>' +
    values.map((value) => '<td>' + escape(value) + '</td>').join('') + '</tr>').join('');
  return `<section class="card" aria-labelledby="${id}">
    <h2 id="${id}">${title}</h2>
    ${note ? '<p>' + escape(note) + '</p>' : ''}
    ${rows.length ? `<div class="table-scroll" role="region" aria-label="${title}" tabindex="0">
      <table><thead><tr>${header}</tr></thead><tbody>${body}</tbody></table>
    </div>` : `<p>${empty}</p>`}
  </section>`;
}

function renderInsights(insights) {
  const money = (value) => exactDecimal(value, 2) + ' TL';
  return tableSection('statement', 'Cari hareketler', ['Evrak', 'Tarih', 'Borç', 'Alacak', 'Bakiye'],
    insights.movements.map((x) => [x.document, x.date, money(x.debit_minor), money(x.credit_minor), money(x.balance_minor)]),
    'Bu dönemde cari hareket yok.',
    'Açılış: ' + money(insights.opening_minor) + ' · Kapanış: ' + money(insights.closing_minor)) +
    tableSection('future-documents', 'Vadesi gelmemiş evrak', ['Evrak', 'Vade', 'Açık tutar'],
      insights.open_documents.map((x) => [x.document, x.due_date, money(x.open_minor)]),
      'Vadesi gelmemiş açık evrak yok.', 'Açık toplam: ' + money(insights.total_open_minor)) +
    tableSection('top-products', 'En çok satın alınan ürünler', ['Ürün', 'Net miktar', 'Birim'],
      insights.top_products.map((x) => [x.sku, exactDecimal(x.net_base_milli, 3), x.base_unit]),
      'Bu dönemde net faturalanmış ürün yok.', 'Faturalanan miktardan iadeler düşülür.');
}

async function renderCreditPreview() {
  const amounts = [3, 5];
  const labels = {
    eligible: 'Limit içinde', denied: 'Uygun değil',
    review_required: 'İnceleme gerekli', indeterminate: 'Karar verilemedi',
  };
  const currency = (value) => exactDecimal(value, 2) + ' TL';
  const [profile, ...previews] = await Promise.all([
    gateway.dealerProfile(),
    ...amounts.map((amount) => gateway.creditPreview('DEMO-SKU', amount, 'W1')),
  ]);
  const rows = previews.map((value, index) => [
    amounts[index] + ' adet', labels[value.status],
    'gross_minor' in value ? currency(value.gross_minor) : 'Doğrulanmadı',
    'available_credit_minor' in value ? currency(value.available_credit_minor) : 'Doğrulanmadı',
  ]);
  return tableSection('dealer-profile', 'Bayi profili', ['Bayi', 'Cari hesap', 'Ödeme koşulu', 'Durum'],
    [[profile.display_name, profile.account_code, profile.payment_terms_code, profile.active ? 'Aktif' : 'Pasif']], '') +
    tableSection('credit-preview', 'Limit ön kontrolü', ['Miktar', 'Sonuç', 'Vergi dahil', 'Kullanılabilir limit'],
      rows, '', 'Sipariş yazma yetkisi vermez. Bu ayar, katalog panelinden ayrı sentetik veri kullanır.');
}

const securityHeaders = {
  'Cache-Control': 'no-store',
  'Content-Security-Policy': "default-src 'none'; style-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'",
  'X-Content-Type-Options': 'nosniff',
};

const server = createServer({ requestTimeout: 5000 }, async (req, res) => {
  const send = (status, type, body, extra = {}) => {
    res.writeHead(status, { ...securityHeaders, 'Content-Type': type + '; charset=utf-8', ...extra });
    res.end(req.method === 'HEAD' ? undefined : body);
  };
  if (req.headers.host !== '127.0.0.1:' + panelPort || !['/', '/risk', '/panel.css'].includes(req.url)) {
    return send(404, 'text/plain', 'Sayfa bulunamadı.');
  }
  if (!['GET', 'HEAD'].includes(req.method)) {
    return send(405, 'text/plain', 'Bu yöntem desteklenmiyor.', { Allow: 'GET, HEAD' });
  }
  if (req.url === '/panel.css') return send(200, 'text/css', css);
  if (req.url === '/risk') {
    try {
      return send(200, 'text/html', page(await renderCreditPreview()));
    } catch {
      return send(503, 'text/html', page('<p class="card">Bayi profili ve limit ön kontrolü doğrulanamıyor. Ayrı yerel risk servisini ve ağ geçidi ayarını kontrol edin.</p>'));
    }
  }

  const [catalog, orders, insights] = await Promise.allSettled([
    Promise.all([
      gateway.product(sku),
      gateway.stock(sku, warehouse),
      ...amounts.map((amount) => gateway.price(sku, amount)),
    ]).then(([product, stock, ...quotes]) => render(product, stock, quotes)),
    gateway.orders(...orderPeriod).then((result) => renderOrders(result.orders)),
    gateway.insights(...orderPeriod, 'TRY').then(renderInsights),
  ]);
  const content = (catalog.status === 'fulfilled' ? catalog.value :
    '<p class="card">Katalog şu anda doğrulanamıyor.</p>') +
    (orders.status === 'fulfilled' ? orders.value : '<p class="card">Siparişler şu anda doğrulanamıyor.</p>') +
    (insights.status === 'fulfilled' ? insights.value : '<p class="card">Cari hareketler, açık evrak ve ürün sıralaması şu anda doğrulanamıyor.</p>');
  const complete = [catalog, orders, insights].every((result) => result.status === 'fulfilled');
  send(complete ? 200 : 503, 'text/html', page(content));
});

server.on('error', () => {
  console.error('Could not bind the panel to 127.0.0.1:' + panelPort + '.');
  process.exitCode = 1;
});
server.listen(panelPort, '127.0.0.1', () => {
  console.log('NetOpenX Kit demo: http://127.0.0.1:' + panelPort);
});
