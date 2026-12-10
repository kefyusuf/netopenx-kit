<?php
declare(strict_types=1);

use Symfony\Component\Process\Process;

require dirname(__DIR__).'/tests/laravel/vendor/autoload.php';
$root = dirname(__DIR__);
$listener = stream_socket_server('tcp://127.0.0.1:0');
if ($listener === false) { throw new RuntimeException('Cannot allocate loopback port'); }
$host = stream_socket_get_name($listener, false);
fclose($listener);
$server = new Process([PHP_BINARY, '-S', $host, 'tests/mock-router.php'], $root);
$server->start();
function check(bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}
function invoke(string $target, string $command, array $args = [], array $overrides = []): array {
    global $root, $host;
    $process = new Process(
        $target === 'php' ? [PHP_BINARY, 'bin/netopenx', $command, ...$args] : [PHP_BINARY, 'artisan', 'netsis:'.$command, ...$args],
        $root.($target === 'php' ? '/examples/standalone' : '/tests/laravel'),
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
    $installed = json_decode(file_get_contents($root.'/examples/standalone/vendor/composer/installed.json'), true, flags: JSON_THROW_ON_ERROR);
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
    $timeout = invoke('php', 'item:show', ['SLOW']);
    check($timeout[0] === 3 && $timeout[1]['status'] === 'timeout', 'Timeout not distinguished');
    echo "PASS real HTTP timeout and independent installation\n";
    echo "23 scenarios passed\n";
} finally {
    $server->stop(0.5);
}
