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
    $timeout = invoke('php', 'item:show', ['SLOW']);
    check($timeout[0] === 3 && $timeout[1]['status'] === 'timeout', 'Timeout not distinguished');
    echo "PASS real HTTP timeout and independent installation\n";
    echo "11 scenarios passed\n";
} finally {
    $server->stop(0.5);
}
