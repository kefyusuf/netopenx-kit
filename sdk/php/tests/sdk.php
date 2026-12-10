<?php

declare(strict_types=1);

use Kefyusuf\NetOpenX\DemoDealerPanel;
use Kefyusuf\NetOpenX\LocalGatewayClient;
use Kefyusuf\NetOpenX\ReadFailure;

require __DIR__.'/../examples/standalone/vendor/autoload.php';

function verify(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

$pending = (new DemoDealerPanel('MEMBER-A'))->orders('2026-12-01', '2026-12-10', 'pending');
verify(array_column($pending['orders'], 'reference') === ['B2B-A-002'], 'PHP pending portal list');
verify($pending['orders'][0]['erp_approval'] === 'not_submitted', 'PHP preserves independent approvals');
verify(!class_exists('Illuminate\\Support\\ServiceProvider'), 'Standalone PHP must not install Laravel');

foreach (['http://localhost:8747', 'https://example.invalid:8747'] as $url) {
    try {
        new LocalGatewayClient($url, 'demo-a');
        throw new RuntimeException('Non-loopback config accepted');
    } catch (ReadFailure $error) {
        verify($error->kind === 'invalid_config', 'Wrong PHP configuration error');
    }
}

echo "PASS native PHP SDK without Laravel\n";
