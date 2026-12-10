<?php
declare(strict_types=1);

use Symfony\Component\Process\Process;

require dirname(__DIR__, 3).'/sdk/laravel/test-app/vendor/autoload.php';
$root = dirname(__DIR__, 3);
$listener = stream_socket_server('tcp://127.0.0.1:0');
if ($listener === false) { throw new RuntimeException('Cannot allocate loopback port'); }
$host = stream_socket_get_name($listener, false);
fclose($listener);
$server = new Process([PHP_BINARY, '-S', $host, 'sdk/php/tests/mock-router.php'], $root);
$server->start();
function check(bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}
function invoke(string $target, string $command, array $args = [], array $overrides = []): array {
    global $root, $host;
    $process = new Process(
        $target === 'php' ? [PHP_BINARY, 'bin/netopenx', $command, ...$args] : [PHP_BINARY, 'artisan', 'netsis:'.$command, ...$args],
        $root.($target === 'php' ? '/sdk/php/examples/standalone' : '/sdk/laravel/test-app'),
        [...['NETOPENX_MOCK_URL' => 'http://'.$host, 'NETOPENX_MOCK_TOKEN' => 'local-read-demo'], ...$overrides]
    );
    $exit = $process->run();
    $out = json_decode(trim($process->getOutput()), true);
    check(is_array($out), 'Missing JSON from '.$target.': '.$process->getOutput().$process->getErrorOutput());
    return [$exit, $out];
}
try {
    for ($i = 0; $i < 100; $i++) {
        $conn = @stream_socket_client('tcp://'.$host, $errno, $error, 0.05);
        if ($conn) { fclose($conn); break; }
        usleep(20000);
    }
    $installed = json_decode(file_get_contents($root.'/sdk/php/examples/standalone/vendor/composer/installed.json'), true, flags: JSON_THROW_ON_ERROR);
    $names = array_column($installed['packages'], 'name');
    check($names === ['kefyusuf/netopenx-php'], 'Standalone unexpectedly depends on Laravel or other packages');
    foreach ([
        ['doctor', [], 0, 'ok'],
        ['item:show', ['DEMO-SKU'], 0, 'ok'],
        ['account:show', ['DEMO-CARI'], 0, 'ok'],
        ['item:show', ['MISSING'], 2, 'not_found'],
        ['item:show', ['DENIED'], 2, 'forbidden'],
        ['item:show', ['BROKEN'], 3, 'invalid_response'],
        ['item:show', ['MISMATCH'], 3, 'invalid_response'],
        ['item:show', ['../BAD'], 2, 'invalid_input'],
        ['doctor', [], 2, 'unauthorized', ['NETOPENX_MOCK_TOKEN' => 'wrong-fixture-token']],
        ['doctor', [], 2, 'invalid_config', ['NETOPENX_MOCK_URL' => 'https://example.invalid:443']],
    ] as $case) {
        [$command, $args, $expectedExit, $expectedStatus] = $case;
        $left = invoke('php', $command, $args, $case[4] ?? []);
        $right = invoke('laravel', $command, $args, $case[4] ?? []);
        check($left === $right, 'Different outcomes: '.json_encode([$case, $left, $right]));
        check($left[0] === $expectedExit && ($left[1]['status'] ?? null) === $expectedStatus
            && ($left[1]['mode'] ?? null) === 'mock', 'Wrong result: '.json_encode([$case, $left]));
        if ($args === ['DEMO-SKU'] || $args === ['DEMO-CARI']) {
            check($left[1]['record']['code'] === $args[0], 'Wrong record returned');
        }
        if ($expectedStatus === 'unauthorized') {
            check($left[1]['checks']['reachability'] === 'ok'
                && $left[1]['checks']['mock_protected_read'] === 'unauthorized', 'Doctor flattened checks');
        }
        echo 'PASS parity: '.$command.' '.$expectedStatus.PHP_EOL;
    }
    $base = ['DEMO-SKU', 'DEMO-FIRM', 'MAIN'];
    foreach ([
        ['catalog:show', ['DEMO-SKU'], 0, 'ok', ['barcode' => '0123456789012', 'unit' => 'PCS', 'active' => true, 'attributes' => ['color' => 'blue', 'size' => 'M']]],
        ['stock:show', [...$base, 'W1'], 0, 'ok', ['physical' => '12.500', 'reserved' => '2.250', 'sellable' => '10.250']],
        ['stock:show', [...$base, 'EMPTY'], 0, 'ok', ['physical' => '0.000', 'reserved' => '0.000', 'sellable' => '0.000']],
        ['stock:show', [...$base, 'NEGATIVE'], 0, 'ok', ['physical' => '-1.500', 'reserved' => '0.250', 'sellable' => '0.000']],
        ['stock:show', [...$base, 'STALE'], 3, 'stale', null],
        ['stock:show', [...$base, 'FUTURE'], 3, 'invalid_response', null],
        ['stock:show', [...$base, 'MALFORMED'], 3, 'invalid_response', null],
        ['stock:show', [...$base, 'MISMATCH'], 3, 'invalid_response', null],
        ['stock:show', [...$base, 'OFFLINE'], 3, 'unavailable', null],
        ['stock:show', [...$base, 'MISSING'], 2, 'not_found', null],
        ['stock:show', ['DEMO-SKU', 'OTHER-FIRM', 'MAIN', 'W1'], 2, 'forbidden', null],
        ['stock:show', [...$base, '../W1'], 2, 'invalid_input', null],
    ] as [$command, $args, $exit, $status, $fields]) {
        $expected = null;
        foreach (['php', 'laravel'] as $target) {
            [$actual, $out] = invoke($target, $command, $args);
            check($actual === $exit && ($out['mode'] ?? '') === 'mock' && ($out['status'] ?? '') === $status,
                'Unexpected '.json_encode([$target, $command, $args, $actual, $out]));
            if ($fields !== null) {
                $value = $out[$command === 'stock:show' ? 'stock' : 'item'] ?? [];
                foreach ($fields as $key => $val) {
                    check(($value[$key] ?? null) === $val, 'Mismatch: '.$key);
                }
                if ($command === 'stock:show') {
                    check(($value['code'] ?? '') === $args[0] && ($value['company'] ?? '') === $args[1]
                        && ($value['branch'] ?? '') === $args[2] && ($value['warehouse'] ?? '') === $args[3],
                        'Returned warehouse scope mismatch');
                    check(abs(time() - strtotime($value['observed_at'] ?? '')) <= 10, 'Invalid observation time');
                    unset($out['stock']['observed_at']);
                }
            } else {
                check(!isset($out['stock']) && !isset($out['item']), 'Non-success must not masquerade as known data');
            }
            if ($expected !== null) {
                check($expected === $out, 'Catalog/stock entry points disagree');
            }
            $expected = $out;
        }
        echo 'PASS parity: '.$command.' '.end($args).' '.$status.PHP_EOL;
    }
    foreach ([
        ['dealer:show', [], 'MEMBER-A', 0, 'ok', ['dealer_id' => 'BAYI-A', 'account_code' => 'CARI-A', 'payment_terms_code' => 'NET30']],
        ['dealer:show', [], 'MEMBER-B', 0, 'ok', ['dealer_id' => 'BAYI-B', 'account_code' => 'CARI-B', 'payment_terms_code' => 'PREPAID']],
        ['dealer:show', [], '', 2, 'forbidden', null],
        ['dealer:show', [], 'CARI-A', 2, 'forbidden', null],
        ['price:show', ['DEMO-SKU','3'], 'MEMBER-A', 0, 'ok', ['dealer_id' => 'BAYI-A', 'unit_price_minor' => 120000, 'min_quantity' => 1, 'vat_included' => false, 'currency' => 'TRY']],
        ['price:show', ['DEMO-SKU','3'], 'MEMBER-B', 0, 'ok', ['dealer_id' => 'BAYI-B', 'unit_price_minor' => 135000, 'price_list' => 'LIST-B']],
        ['price:show', ['DEMO-SKU','10'], 'MEMBER-A', 0, 'ok', ['unit_price_minor' => 110000, 'quantity' => 10, 'min_quantity' => 10]],
        ['price:show', ['EXPIRED','2'], 'MEMBER-A', 3, 'stale', null],
        ['price:show', ['FUTURE-PRICE','2'], 'MEMBER-A', 3, 'not_effective', null],
        ['price:show', ['FOREIGN-QUOTE','2'], 'MEMBER-A', 3, 'invalid_response', null],
        ['price:show', ['BAD-PRICE','2'], 'MEMBER-A', 3, 'invalid_response', null],
        ['price:show', ['MISSING','2'], 'MEMBER-A', 2, 'not_found', null],
        ['price:show', ['DEMO-SKU','0'], 'MEMBER-A', 2, 'invalid_input', null],
    ] as [$command, $args, $subject, $exit, $status, $fields]) {
        $env = ['NETOPENX_DEMO_SUBJECT' => $subject];
        $left = invoke('php', $command, $args, $env);
        $right = invoke('laravel', $command, $args, $env);
        check($left === $right && $left[0] === $exit && ($left[1]['status'] ?? '') === $status,
            'Dealer/price parity '.json_encode([$command, $left, $right]));
        $data = $left[1][$command === 'dealer:show' ? 'dealer' : 'quote'] ?? null;
        if ($fields === null) {
            check($data === null, 'Failure leaked a dealer result');
        } else {
            foreach ($fields as $key => $value) {
                check(($data[$key] ?? null) === $value, 'Unexpected dealer/price field '.$key);
            }
        }
        echo 'PASS dealer parity: '.$command.' '.$subject.' '.$status.PHP_EOL;
    }
    foreach ([
        ['MEMBER-A', ['DEMO-SKU','3','W1'], 0, 'eligible', 'within_limit', 432000],
        ['MEMBER-A', ['DEMO-SKU','5','W1'], 2, 'denied', 'credit_limit_exceeded', 720000],
        ['MEMBER-B', ['DEMO-SKU','3','W1'], 2, 'review_required', 'credit_limit_exceeded', 486000],
        ['RISK-EXACT', ['DEMO-SKU','3','W1'], 0, 'eligible', 'within_limit', 432000],
        ['MEMBER-A', ['ROUNDING','1','W1'], 0, 'eligible', 'within_limit', 4],
        ['MEMBER-A', ['DEMO-SKU','1','EMPTY'], 2, 'denied', 'insufficient_stock', null],
        ['MEMBER-A', ['DEMO-SKU','1','STALE'], 3, 'indeterminate', 'stock_stale', null],
        ['MEMBER-A', ['DEMO-SKU','1','OFFLINE'], 3, 'indeterminate', 'stock_unavailable', null],
        ['MEMBER-A', ['EXPIRED','2','W1'], 3, 'indeterminate', 'price_stale', null],
        ['RISK-STALE', ['DEMO-SKU','3','W1'], 3, 'indeterminate', 'risk_stale', null],
        ['RISK-OFFLINE', ['DEMO-SKU','3','W1'], 3, 'indeterminate', 'risk_unavailable', null],
        ['RISK-FOREIGN', ['DEMO-SKU','3','W1'], 3, 'indeterminate', 'risk_invalid_response', null],
        ['RISK-INACTIVE', ['DEMO-SKU','3','W1'], 2, 'denied', 'dealer_inactive', null],
    ] as [$subject, $args, $exit, $decision, $reason, $gross]) {
        $env = ['NETOPENX_DEMO_SUBJECT' => $subject];
        $left = invoke('php', 'order:preview', $args, $env);
        $right = invoke('laravel', 'order:preview', $args, $env);
        [$code, $view] = $left;
        check($left === $right && $code === $exit && ($view['status'] ?? '') === $decision
            && ($view['reason'] ?? '') === $reason && ($view['write_authorized'] ?? null) === false
            && ($view['gross_minor'] ?? null) === $gross,
            'Risk preview parity '.json_encode([$subject, $args, $left, $right]));
        echo 'PASS order preview: '.$subject.' '.$reason.PHP_EOL;
    }
    foreach (['php', 'laravel'] as $target) {
        [$code, $out] = invoke($target, 'order:preview', ['DEMO-SKU','3','W1'], ['NETOPENX_DEMO_SUBJECT' => '']);
        check($code === 2 && ($out['status'] ?? '') === 'forbidden' && !isset($out['gross_minor']), 'Risk identity required');
    }
    $timeout = invoke('php', 'item:show', ['SLOW']);
    check($timeout[0] === 3 && $timeout[1]['status'] === 'timeout', 'Timeout not distinguished');
    echo "PASS real HTTP timeout and independent installation\n";
    echo "50 scenarios passed\n";
} finally {
    $server->stop(0.5);
}
