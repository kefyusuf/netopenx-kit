<?php

declare(strict_types=1);

// Loopback training service only. Routes and data below do NOT form a vendor contract.
function reply(int $code, array $data): never
{
    http_response_code($code);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_THROW_ON_ERROR);
    exit;
}

if (($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1') {
    reply(403, ['error' => 'loopback_only']);
}
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];
if ($method === 'GET' && $path === '/api/v2/public/Ping') {
    reply(200, ['mock' => true, 'message' => 'OK']);
}
if ($method === 'POST' && $path === '/api/v2/token') {
    if (($_POST['grant_type'] ?? '') !== 'mock_demo') {
        reply(400, ['error' => 'mock_grant_only']);
    }
    reply(200, ['access_token' => 'local-demo-token-not-a-secret', 'token_type' => 'bearer']);
}
if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer local-demo-token-not-a-secret') {
    reply(401, ['error' => 'mock_token_required']);
}

$db = new PDO('sqlite:'.(getenv('NETSIS_MOCK_DB') ?: __DIR__.'/../storage/mock.sqlite'));
$db->exec('PRAGMA busy_timeout = 5000');
$db->exec('CREATE TABLE IF NOT EXISTS orders (
    id INTEGER PRIMARY KEY, order_id TEXT NOT NULL UNIQUE, fingerprint TEXT NOT NULL
)');
$db->exec('CREATE TABLE IF NOT EXISTS writes (id INTEGER PRIMARY KEY)');
if ($method === 'GET' && preg_match('~\A/demo/orders/([A-Z0-9][A-Z0-9_-]{0,63})\z~', $path, $match)) {
    $query = $db->prepare('SELECT id, order_id, fingerprint FROM orders WHERE order_id = ?');
    $query->execute([$match[1]]);
    $row = $query->fetch(PDO::FETCH_ASSOC);
    if ($row === false) {
        reply(404, ['error' => 'no_mock_document']);
    }
    reply(200, ['order_id' => $row['order_id'], 'fingerprint' => $row['fingerprint'], 'document' => 'MOCK-'.$row['id']]);
}
if ($method !== 'POST' || $path !== '/api/v2/ItemSlips') {
    reply(404, ['error' => 'unknown_mock_route']);
}
$db->exec('INSERT INTO writes DEFAULT VALUES');
$scenario = $_SERVER['HTTP_X_DEMO_SCENARIO'] ?? 'normal';
if ($scenario === 'unavailable') {
    reply(503, ['error' => 'simulated_unavailable']);
}
$raw = file_get_contents('php://input', false, null, 0, 1048577);
$input = strlen($raw) <= 1048576 ? json_decode($raw, true) : null;
$order = $input['demo_order'] ?? null;
$hash = $input['demo_fingerprint'] ?? null;
$id = $order['order_id'] ?? null;
if (! is_string($id) || ! preg_match('/\A[A-Z0-9][A-Z0-9_-]{0,63}\z/', $id)) {
    reply(422, ['field' => 'order_id']);
}
if (! is_string($hash) || ! hash_equals(hash('sha256', json_encode($order, JSON_THROW_ON_ERROR)), $hash)) {
    reply(422, ['field' => 'demo_fingerprint']);
}
if (($order['customer_code'] ?? null) !== 'C-DEMO') {
    reply(422, ['field' => 'customer_code']);
}
$lines = $order['lines'] ?? null;
if (! is_array($lines) || ! array_is_list($lines) || count($lines) < 1 || count($lines) > 50) {
    reply(422, ['field' => 'lines']);
}
foreach ($lines as $i => $line) {
    if (! in_array($line['sku'] ?? null, ['SKU-DEMO-1', 'SKU-DEMO-2'], true)) {
        reply(422, ['field' => "lines.$i.sku"]);
    }
}
$insert = $db->prepare('INSERT INTO orders (order_id, fingerprint) VALUES (?, ?) ON CONFLICT(order_id) DO NOTHING');
$insert->execute([$id, $hash]);
if ($insert->rowCount() !== 1) {
    reply(409, ['error' => 'mock_document_already_exists']);
}
$document = 'MOCK-'.$db->lastInsertId();
if ($scenario === 'lost-response') {
    // Commit already happened. Wait longer than the Laravel client's timeout.
    usleep(1400000);
}
reply(201, ['order_id' => $id, 'fingerprint' => $hash, 'document' => $document]);
