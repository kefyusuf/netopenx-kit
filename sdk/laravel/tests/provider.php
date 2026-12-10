<?php
declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Kefyusuf\NetOpenX\Laravel\NetOpenXServiceProvider;
use Kefyusuf\NetOpenX\MockReadClient;
use Kefyusuf\NetOpenX\ReadFailure;

$consumer = dirname(__DIR__).'/test-app';
require $consumer.'/vendor/autoload.php';

$app = Application::configure(basePath: $consumer)
    ->withRouting(commands: $consumer.'/routes/console.php')
    ->withExceptions()
    ->create();
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
// Laravel's CLI exception renderer only prints the error when called from this test script.
set_exception_handler(static function (Throwable $failure): never {
    fwrite(STDERR, (string) $failure.PHP_EOL);
    exit(1);
});

if (! $app->getProvider(NetOpenXServiceProvider::class)) {
    throw new RuntimeException('NetOpenX service provider was not discovered by Composer.');
}

$app['config']->set('netopenx.mock_url', 'http://localhost:8746');
$app['config']->set('netopenx.mock_token', 'local-test');
try {
    $app->make(MockReadClient::class);
    throw new RuntimeException('Mock client did not use the configured URL.');
} catch (ReadFailure $failure) {
    if ($failure->kind !== 'invalid_config') {
        throw $failure;
    }
}

$app['config']->set('netopenx.mock_url', 'http://127.0.0.1:8746');
if (! $app->make(MockReadClient::class) instanceof MockReadClient) {
    throw new RuntimeException('Mock client was not bound by the service provider.');
}

$exit = $kernel->call('netsis:stock:show', [
    'code' => 'BAD/SKU',
    'company' => 'C1',
    'branch' => 'B1',
    'warehouse' => 'W1',
]);
$body = json_decode($kernel->output(), associative: true, flags: JSON_THROW_ON_ERROR);
if ($exit !== 2 || $body !== ['mode' => 'mock', 'status' => 'invalid_input']) {
    throw new RuntimeException('Artisan stock command did not preserve the SDK failure contract.');
}

$app['config']->set('netopenx.gateway_url', 'https://127.0.0.1:8747');
$app['config']->set('netopenx.order_lab_url', 'http://127.0.0.1:1');
$app['config']->set('netopenx.order_lab_token', 'demo-a');
foreach ([
    ['health', [], 'invalid_config'],
    ['submit', ['../REF', 'DEMO-SKU', '1', 'W1'], 'invalid_input'],
] as [$operation, $values, $error]) {
    $exit = $kernel->call('netsis:demo', compact('operation', 'values'));
    $body = json_decode($kernel->output(), associative: true, flags: JSON_THROW_ON_ERROR);
    if ($exit !== 2 || $body !== ['code' => $error]) {
        throw new RuntimeException('Unexpected fixture command response for '.$operation);
    }
}

echo "PASS Laravel provider discovery, binding and legacy and fixture Artisan commands\n";
