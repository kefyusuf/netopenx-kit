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

echo "PASS Laravel provider discovery, binding and Artisan command\n";
