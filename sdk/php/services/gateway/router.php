<?php
declare(strict_types=1);

// Local synthetic fixture only. It has no ERP connection.
function reply(int $status, array $body): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode($body, JSON_THROW_ON_ERROR);
    exit;
}

if (PHP_SAPI !== 'cli-server' || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1'
    || !preg_match('/\A127\.0\.0\.1:[0-9]{1,5}\z/', $_SERVER['HTTP_HOST'] ?? '')) {
    reply(404, ['code' => 'not_found']);
}
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    reply(405, ['code' => 'method_not_allowed']);
}
$uri = $_SERVER['REQUEST_URI'] ?? '';
if (str_contains($uri, '?')) {
    reply(400, ['code' => 'invalid_input']);
}
if ($uri === '/v1/health') {
    reply(200, ['status' => 'ok', 'component' => 'gateway']);
}
$kind = match (true) {
    $uri === '/v1/dealer/profile' => 'profile',
    preg_match('~\A/v1/dealer/credit-preview/([^/]+)/([^/]+)/([^/]+)\z~', $uri, $parts) === 1 => 'preview',
    preg_match('~\A/v1/dealer/insights/([^/]+)/([^/]+)/([^/]+)\z~', $uri, $parts) === 1 => 'insights',
    preg_match('~\A/v1/dealer/orders/([^/]+)/([^/]+)/([^/]+)\z~', $uri, $parts) === 1 => 'orders',
    preg_match('~\A/v1/catalog/items/([^/]+)/warehouses/([^/]+)/stock\z~', $uri, $parts) === 1 => 'stock',
    preg_match('~\A/v1/catalog/items/([^/]+)/price/([^/]+)\z~', $uri, $parts) === 1 => 'price',
    preg_match('~\A/v1/catalog/items/([^/]+)\z~', $uri, $parts) === 1 => 'product',
    default => null,
};
if ($kind === null) {
    reply(404, ['code' => 'not_found']);
}
$dealer = match ($_SERVER['HTTP_AUTHORIZATION'] ?? '') {
    'Bearer demo-a' => 'A',
    'Bearer demo-b' => 'B',
    default => null,
};
if ($dealer === null) {
    reply(401, ['code' => 'unauthenticated']);
}
if (in_array($kind, ['profile', 'preview'], true)) {
    require __DIR__.'/preview.php';
    replyPreview($kind, $dealer, $parts ?? []);
}
if (in_array($kind, ['orders', 'insights'], true)) {
    // Explicit local fixture imports keep the no-Composer quickstart runnable.
    foreach (['ReadFailure', 'DemoDealerContext', 'DemoPanelData', 'DemoDealerPanel'] as $class) {
        require_once __DIR__.'/../../src/'.$class.'.php';
    }
    try {
        $panel = new \Kefyusuf\NetOpenX\DemoDealerPanel('MEMBER-'.$dealer);
        [$from, $to, $option] = array_slice($parts, 1);
        if ($kind === 'orders') {
            reply(200, ['orders' => $panel->orders($from, $to, $option)['orders']]);
        }
        $statement = $panel->statement($option, $from, $to);
        $open = $panel->openDocuments($option, $to);
        $ranking = $panel->topProducts($from, $to, '5');
    } catch (\Kefyusuf\NetOpenX\ReadFailure $failure) {
        if ($failure->kind === 'invalid_input') {
            reply(400, ['code' => 'invalid_input']);
        }
        reply(503, ['code' => 'upstream_unavailable']);
    }
    reply(200, [
        'currency' => $option, 'from' => $from, 'to' => $to,
        'opening_minor' => (string) $statement['opening_minor'],
        'closing_minor' => (string) $statement['closing_minor'],
        'movements' => array_map(static fn (array $row): array => [
            'document' => $row['document'], 'date' => $row['date'],
            'debit_minor' => (string) $row['debit_minor'], 'credit_minor' => (string) $row['credit_minor'],
            'balance_minor' => (string) $row['balance_minor'],
        ], $statement['transactions']),
        'total_open_minor' => (string) $open['total_open_minor'],
        'open_documents' => array_map(static fn (array $row): array => [
            'document' => $row['document'], 'due_date' => $row['due_date'], 'open_minor' => (string) $row['open_minor'],
        ], $open['documents']),
        'top_products' => array_map(static fn (array $row): array => [
            'sku' => $row['sku'], 'base_unit' => $row['base_unit'], 'net_base_milli' => (string) $row['net_base_milli'],
        ], $ranking['products']),
    ]);
}
$sku = $parts[1];
$value = $parts[2] ?? null;
if (!preg_match('/\A[A-Z0-9][A-Z0-9_-]{0,63}\z/', $sku)) {
    reply(400, ['code' => 'invalid_input']);
}
if ($kind === 'price' && (!preg_match('/\A[1-9][0-9]{0,6}\z/', $value) || (int) $value > 1000000)) {
    reply(400, ['code' => 'invalid_input']);
}
if ($kind === 'stock' && !preg_match('/\A[A-Z0-9][A-Z0-9_-]{0,63}\z/', $value)) {
    reply(400, ['code' => 'invalid_input']);
}

if ($kind !== 'stock') {
    $product = match ($sku) {
        'DEMO-SKU' => ['name' => 'Örnek ürün', 'barcode' => '0123456789012'],
        'DEMO-PRIVATE' => $dealer === 'A' ? ['name' => 'Bayiye özel ürün', 'barcode' => null] : null,
        'DEMO-OFFLINE', 'DEMO-EXPIRED' => $dealer === 'A' ? ['name' => 'Sentetik kontrol ürünü', 'barcode' => null] : null,
        default => null,
    };
    if ($product === null) {
        reply(404, ['code' => 'not_found']);
    }
    if ($kind === 'product') {
        reply(200, [
            'sku' => $sku, ...$product, 'unit' => 'ADET', 'active' => true,
            'attributes' => ['color' => 'Blue', 'material' => 'Steel'],
        ]);
    }
    if ($sku === 'DEMO-OFFLINE') {
        reply(503, ['code' => 'upstream_unavailable']);
    }
    $count = (int) $value;
    $tier = $dealer === 'A' && $count >= 10 ? 10 : 1;
    $effective = '2020-01-01T00:00:00Z';
    $until = $sku === 'DEMO-EXPIRED' ? '2021-01-01T00:00:00Z' : '2099-01-01T00:00:00Z';
    $now = gmdate('Y-m-d\TH:i:s\Z');
    if ($now < $effective || $now >= $until) {
        reply(404, ['code' => 'not_found']);
    }
    reply(200, [
        'sku' => $sku, 'quantity' => $count, 'min_quantity' => $tier, 'unit' => 'ADET',
        'unit_price_minor' => $dealer === 'B' ? '135000' : ($tier === 10 ? '110000' : '120000'),
        'currency' => 'TRY', 'vat_basis_points' => 2000, 'vat_included' => false,
        'effective_at' => $effective, 'valid_until' => $until,
    ]);
}

$warehouse = $value;
if ($dealer !== 'A' || $sku !== 'DEMO-SKU') {
    reply(404, ['code' => 'not_found']);
}
$quantity = match ($warehouse) {
    'W1' => '0.000',
    'EXACT' => '9007199254740993.001',
    default => null,
};
if ($warehouse === 'OFFLINE') {
    reply(503, ['code' => 'upstream_unavailable']);
}
if ($quantity === null) {
    reply(404, ['code' => 'not_found']);
}
reply(200, [
    'sku' => $sku,
    'warehouse' => $warehouse,
    'unit' => 'ADET',
    'available_quantity' => $quantity,
    'observed_at' => '2026-12-10T00:00:00Z',
]);
