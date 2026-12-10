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
if ($path === '/demo/warehouse-availability') {
    $scope = ['code' => $_GET['code'] ?? '', 'company' => $_GET['company'] ?? '',
        'branch' => $_GET['branch'] ?? '', 'warehouse' => $_GET['warehouse'] ?? ''];
    if ($scope['company'] !== 'DEMO-FIRM' || $scope['branch'] !== 'MAIN') {
        answer(403, ['status' => 'forbidden']);
    }
    $fixture = match ($scope['warehouse']) {
        'W1' => ['physical' => '12.500', 'reserved' => '2.250'],
        'EMPTY' => ['physical' => '0.000', 'reserved' => '0.000'],
        'NEGATIVE' => ['physical' => '-1.500', 'reserved' => '0.250'],
        'STALE', 'FUTURE', 'MISMATCH' => ['physical' => '12.500', 'reserved' => '2.250'],
        'MALFORMED' => ['physical' => '12.500', 'reserved' => '-0.250'],
        'OFFLINE' => answer(503, ['status' => 'unavailable']),
        default => answer(404, ['status' => 'missing']),
    };
    if ($scope['code'] !== 'DEMO-SKU') {
        answer(404, ['status' => 'missing']);
    }
    $observed = $scope['warehouse'] === 'STALE' ? '2020-01-02T03:04:05Z'
        : ($scope['warehouse'] === 'FUTURE' ? '2099-01-02T03:04:05Z'
        : gmdate('Y-m-d\\TH:i:s\\Z'));
    if ($scope['warehouse'] === 'MISMATCH') {
        $scope['warehouse'] = 'OTHER';
    }
    answer(200, ['mock' => true, 'stock' => [...$scope, ...$fixture, 'observed_at' => $observed]]);
}
match ($path) {
    '/api/v2/Items/DEMO-SKU' => answer(200, ['mock' => true, 'record' => [
        'code' => 'DEMO-SKU', 'name' => 'Örnek ürün', 'barcode' => '0123456789012',
        'unit' => 'PCS', 'active' => true, 'attributes' => ['color' => 'blue', 'size' => 'M'],
    ]]),
    '/api/v2/ARPs/DEMO-CARI' => answer(200, ['mock' => true, 'record' => ['code' => 'DEMO-CARI', 'name' => 'Örnek cari']]),
    '/api/v2/Items/DENIED' => answer(403, ['status' => 'forbidden']),
    '/api/v2/Items/BROKEN' => answer(200, '<unreadable>'),
    '/api/v2/Items/MISMATCH' => answer(200, ['mock' => true, 'record' => ['code' => 'OTHER', 'name' => 'Other']]),
    '/api/v2/Items/SLOW' => (function () { usleep(1300000); answer(200, ['mock' => true]); })(),
    default => answer(404, ['status' => 'missing']),
};
