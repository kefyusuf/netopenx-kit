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
if (!preg_match('~\A/v1/catalog/items/([^/]+)/warehouses/([^/]+)/stock\z~', $uri, $parts)) {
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
[, $sku, $warehouse] = $parts;
foreach ([$sku, $warehouse] as $part) {
    if (!preg_match('/\A[A-Z0-9][A-Z0-9_-]{0,63}\z/', $part)) {
        reply(400, ['code' => 'invalid_input']);
    }
}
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
