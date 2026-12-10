<?php
declare(strict_types=1);

use Kefyusuf\NetOpenX\GatewayCommands;

if (PHP_SAPI === 'cli-server') {
    $path = $_SERVER['REQUEST_URI'];
    if (str_starts_with($path, '/v1/simulation/orders')) {
        file_put_contents((string) getenv('NETOPENX_TEST_WRITES'), $_SERVER['REQUEST_METHOD']."\n", FILE_APPEND);
    }
    header('Content-Type: application/json');
    echo match ($path) {
        '/v1/dealer/orders/2026-12-01/2026-12-10/all' => '{"orders":[]}',
        '/v1/dealer/insights/2026-12-01/2026-12-10/TRY' => '{"currency":"TRY","from":"2026-12-01","to":"2026-12-10","opening_minor":"9007199254740993","closing_minor":"9007199254740993","movements":[],"total_open_minor":"0","open_documents":[],"top_products":[]}',
        '/v1/dealer/insights/2026-12-01/2026-12-10/USD' => '{"currency":"USD","from":"2026-12-01","to":"2026-12-10","opening_minor":9007199254740993,"closing_minor":"0","movements":[],"total_open_minor":"0","open_documents":[],"top_products":[]}',
        '/v1/dealer/credit-preview/DEMO-SKU/1/W1' => '{"status":"eligible","reason":"within_limit","write_authorized":true,"policy_version":"demo-risk-v1","currency":"TRY","gross_minor":"1","available_credit_minor":"1"}',
        '/v1/dealer/profile' => str_repeat(' ', 16385),
        '/v1/simulation/orders' => '{"status":"accepted","document":"ERP-123"}',
        '/v1/simulation/orders/REF' => '{"status":"accepted","document":"SIM-aaaaaaaaaaaaaaaa"}',
        default => throw new RuntimeException('Unexpected fixture path'),
    };
    exit;
}

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'Kefyusuf\\NetOpenX\\')) {
        require __DIR__.'/../src/'.substr($class, strlen('Kefyusuf\\NetOpenX\\')).'.php';
    }
});

$socket = stream_socket_server('tcp://127.0.0.1:0');
if ($socket === false || ($address = stream_socket_get_name($socket, false)) === false) {
    throw new RuntimeException('Unable to allocate fixture port');
}
fclose($socket);
$writes = tempnam(sys_get_temp_dir(), 'netopenx-writes-');
$log = tempnam(sys_get_temp_dir(), 'netopenx-fixture-');
if ($writes === false || $log === false) {
    throw new RuntimeException('Unable to allocate fixture files');
}
$server = proc_open(
    [PHP_BINARY, '-S', $address, __FILE__],
    [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']],
    $pipes, env_vars: [...getenv(), 'NETOPENX_TEST_WRITES' => $writes],
);
if (!is_resource($server)) {
    throw new RuntimeException('Unable to start fixture');
}
fclose($pipes[0]);
try {
    for ($i = 0; $i < 100; ++$i) {
        $conn = @stream_socket_client('tcp://'.$address, $errno, $error, 0.05);
        if ($conn !== false) {
            fclose($conn);
            break;
        }
        usleep(10000);
    }
    if ($i === 100) {
        throw new RuntimeException('Fixture did not listen');
    }
    $url = 'http://'.$address;
    $check = static function ($args, $expected, $gateway = null, $orderLab = null, $orderToken = 'demo-a') use ($url): void {
        $actual = GatewayCommands::run($args, $gateway ?? $url, 'demo-a', $orderLab ?? $url, $orderToken);
        if ($actual !== $expected) {
            throw new RuntimeException(json_encode([$args, $expected, $actual], JSON_THROW_ON_ERROR));
        }
    };
    $check(['orders', '2026-12-01', '2026-12-10', 'all'], [0, ['orders' => []]], orderLab: '');
    $check(['orders', '2026-02-29', '2026-12-10', 'all'], [2, ['code' => 'invalid_input']]);
    $check(['insights', '2026-12-01', '2026-12-10', 'TRY'], [0, [
        'currency' => 'TRY', 'from' => '2026-12-01', 'to' => '2026-12-10',
        'opening_minor' => '9007199254740993', 'closing_minor' => '9007199254740993',
        'movements' => [], 'total_open_minor' => '0', 'open_documents' => [], 'top_products' => [],
    ]]);
    $check(['insights', '2026-12-01', '2026-12-10', 'USD'], [2, ['code' => 'invalid_response']]);
    $check(['credit-preview', 'DEMO-SKU', '1', 'W1'], [2, ['code' => 'invalid_response']]);
    $check(['profile'], [2, ['code' => 'invalid_response']]);
    $submit = ['submit', 'REF', 'DEMO-SKU', '1', 'W1'];
    $check($submit, [2, ['code' => 'invalid_config']], orderLab: '');
    $check($submit, [2, ['code' => 'invalid_config']], orderLab: 'https://127.0.0.1:8747');
    $check($submit, [2, ['code' => 'invalid_config']], orderToken: 'not-a-demo-token');
    $check(['submit', '../REF', 'DEMO-SKU', '1', 'W1'], [2, ['code' => 'invalid_input']]);
    $check(['submit', 'REF', 'DEMO-SKU', '1001', 'W1'], [2, ['code' => 'invalid_input']]);
    $check($submit, [0, ['status' => 'unknown', 'reason' => 'reconcile_required']], gateway: '');
    $check(['reconcile', 'REF'], [0, ['status' => 'accepted', 'document' => 'SIM-aaaaaaaaaaaaaaaa']], gateway: '');
    if (file_get_contents($writes) !== "POST\nGET\n") {
        throw new RuntimeException('Expected one POST and one read-only reconciliation');
    }
    echo "PASS PHP fixture consumer: exact amounts, fail-closed decoding and no write retry\n";
} finally {
    proc_terminate($server);
    proc_close($server);
    unlink($writes);
    unlink($log);
}
