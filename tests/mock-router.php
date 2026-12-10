<?php
declare(strict_types=1);

header('Content-Type: application/json');
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
function answer(int $code, array|string $value): never
{
    http_response_code($code);
    echo is_string($value) ? $value : json_encode($value, JSON_THROW_ON_ERROR);
    exit;
}
if ($_SERVER['REMOTE_ADDR'] !== '127.0.0.1' || $_SERVER['REQUEST_METHOD'] !== 'GET') {
    answer(405, ['status' => 'blocked']);
}
if ($path === '/api/v2/public/Ping') {
    answer(200, ['mock' => true, 'ping' => 'pong']);
}
if ($path === '/api/v2/public/Version') {
    answer(200, ['mock' => true, 'version' => 'mock-1']);
}
if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer local-read-demo') {
    answer(401, ['status' => 'unauthorized']);
}
match ($path) {
    '/api/v2/Items/DEMO-SKU' => answer(200, ['mock' => true, 'record' => ['code' => 'DEMO-SKU', 'name' => 'Örnek ürün']]),
    '/api/v2/ARPs/DEMO-CARI' => answer(200, ['mock' => true, 'record' => ['code' => 'DEMO-CARI', 'name' => 'Örnek cari']]),
    '/api/v2/Items/DENIED' => answer(403, ['status' => 'forbidden']),
    '/api/v2/Items/BROKEN' => answer(200, '<unreadable>'),
    '/api/v2/Items/MISMATCH' => answer(200, ['mock' => true, 'record' => ['code' => 'OTHER', 'name' => 'Other']]),
    '/api/v2/Items/SLOW' => (function () { usleep(1300000); answer(200, ['mock' => true]); })(),
    default => answer(404, ['status' => 'missing']),
};
