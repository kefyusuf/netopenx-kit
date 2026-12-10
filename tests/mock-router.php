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
if ($_SERVER['REMOTE_ADDR'] === '127.0.0.1' && is_string($path) && str_starts_with($path, '/demo/admission/')) {
    require __DIR__.'/mock-admission.php';
    mockAdmission($path);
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
if (in_array($path, ['/demo/dealer/profile', '/demo/dealer/quote', '/demo/dealer/risk'], true)) {
    $scope = match ($_SERVER['HTTP_AUTHORIZATION'] ?? '') {
        'Bearer fixture-dealer-a', 'Bearer fixture-risk-stale', 'Bearer fixture-risk-offline',
        'Bearer fixture-risk-exact', 'Bearer fixture-risk-foreign', 'Bearer fixture-risk-inactive' => ['dealer_id' => 'BAYI-A', 'account_code' => 'CARI-A', 'company' => 'DEMO-FIRM', 'branch' => 'MAIN'],
        'Bearer fixture-dealer-b' => ['dealer_id' => 'BAYI-B', 'account_code' => 'CARI-B', 'company' => 'DEMO-FIRM', 'branch' => 'MAIN'],
        default => answer(403, ['status' => 'forbidden']),
    };
    $isA = $scope['dealer_id'] === 'BAYI-A';
    $list = $isA ? 'LIST-A' : 'LIST-B';
    $token = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if ($path === '/demo/dealer/risk') {
        if ($token === 'Bearer fixture-risk-offline') {
            answer(503, ['status' => 'unavailable']);
        }
        if ($token === 'Bearer fixture-risk-foreign') {
            $scope['account_code'] = 'OTHER';
        }
        answer(200, ['mock' => true, 'risk' => [
            ...$scope, 'currency' => 'TRY', 'policy' => $isA ? 'block' : 'review',
            'limit_minor' => $token === 'Bearer fixture-risk-exact' ? 832000 : ($isA ? 1000000 : 300000),
            'exposure_minor' => $isA ? 300000 : 100000, 'pending_minor' => $isA ? 100000 : 0,
            'observed_at' => $token === 'Bearer fixture-risk-stale' ? '2020-01-01T00:00:00Z' : gmdate('Y-m-d\\TH:i:s\\Z'),
        ]]);
    }
    if ($path === '/demo/dealer/profile') {
        answer(200, ['mock' => true, 'dealer' => [
            ...$scope, 'display_name' => $isA ? 'Örnek Bayi A' : 'Örnek Bayi B',
            'active' => $token !== 'Bearer fixture-risk-inactive', 'price_list' => $list,
            'payment_terms_code' => $isA ? 'NET30' : 'PREPAID',
        ]]);
    }
    $sku = $_GET['sku'] ?? '';
    $quantity = filter_var($_GET['quantity'] ?? null, FILTER_VALIDATE_INT);
    if ($quantity === false || $quantity < 1 || $quantity > 1000000) {
        answer(422, ['status' => 'invalid_input']);
    }
    if (!in_array($sku, ['DEMO-SKU', 'EXPIRED', 'FOREIGN-QUOTE', 'BAD-PRICE', 'FUTURE-PRICE', 'ROUNDING'], true)) {
        answer(404, ['status' => 'not_found']);
    }
    if ($sku === 'FOREIGN-QUOTE') {
        $scope['dealer_id'] = 'OTHER';
    }
    $tier = $quantity >= 10 ? 10 : 1;
    answer(200, ['mock' => true, 'quote' => [
        ...$scope, 'sku' => $sku, 'quantity' => $quantity, 'min_quantity' => $tier,
        'unit' => 'PCS', 'price_list' => $list,
        'unit_price_minor' => match ($sku) {'BAD-PRICE' => -1, 'ROUNDING' => 3, default => $isA ? ($tier === 10 ? 110000 : 120000) : 135000},
        'currency' => 'TRY', 'vat_basis_points' => 2000, 'vat_included' => false,
        'effective_at' => $sku === 'FUTURE-PRICE' ? '2098-01-01T00:00:00Z' : '2020-01-01T00:00:00Z',
        'valid_until' => $sku === 'EXPIRED' ? '2021-01-01T00:00:00Z' : '2099-01-01T00:00:00Z',
    ]]);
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
    if (!in_array($scope['code'], ['DEMO-SKU', 'ROUNDING', 'EXPIRED'], true)) {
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
