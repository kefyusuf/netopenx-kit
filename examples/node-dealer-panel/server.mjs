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

function escape(value) {
  return String(value).replace(/[&<>"']/g, (char) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
  })[char]);
}

function formatPrice(quote) {
  // This fixture is TRY-only; preserve exact kuruş rather than casting to Number.
  if (quote.currency !== 'TRY') throw new Error('unexpected currency');
  const minor = BigInt(quote.unit_price_minor);
  return wholeLira.format(minor / 100n) + ',' + (minor % 100n).toString().padStart(2, '0') + ' TL';
}

function page(content) {
  return `<!doctype html>
<html lang="tr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Bayi fiyat karşılaştırması | NetOpenX Kit</title>
  <link rel="stylesheet" href="/panel.css">
</head>
<body>
<main>
  <header>
    <p class="eyebrow">NETOPENX KIT / YEREL DEMO</p>
    <h1>Bayi fiyat karşılaştırması</h1>
    <p>Aynı ürün için iki miktarda birim fiyatı karşılaştırın.</p>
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
  return page(`<section class="card" aria-labelledby="product">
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
  </section>`);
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
  if (req.headers.host !== '127.0.0.1:' + panelPort || !['/', '/panel.css'].includes(req.url)) {
    return send(404, 'text/plain', 'Sayfa bulunamadı.');
  }
  if (!['GET', 'HEAD'].includes(req.method)) {
    return send(405, 'text/plain', 'Bu yöntem desteklenmiyor.', { Allow: 'GET, HEAD' });
  }
  if (req.url === '/panel.css') return send(200, 'text/css', css);

  try {
    const [product, stock, ...quotes] = await Promise.all([
      gateway.product(sku),
      gateway.stock(sku, warehouse),
      ...amounts.map((amount) => gateway.price(sku, amount)),
    ]);
    send(200, 'text/html', render(product, stock, quotes));
  } catch {
    send(503, 'text/html', page('<p class="card">Katalog şu anda doğrulanamıyor.</p>'));
  }
});

server.on('error', () => {
  console.error('Could not bind the panel to 127.0.0.1:' + panelPort + '.');
  process.exitCode = 1;
});
server.listen(panelPort, '127.0.0.1', () => {
  console.log('NetOpenX Kit demo: http://127.0.0.1:' + panelPort);
});
