<?php
declare(strict_types=1);

use Kefyusuf\NetOpenX\DemoDealerContext;
use Kefyusuf\NetOpenX\MockOrderPreview;
use Kefyusuf\NetOpenX\MockReadClient;
use Kefyusuf\NetOpenX\ReadFailure;

/** Bridge to the opt-in, strictly local legacy read fixture, without Composer. */
function replyPreview(string $kind, string $dealer, array $parts): never
{
    if ($kind === 'preview') {
        [, $sku, $quantity, $warehouse] = $parts;
        if (!preg_match('/\A[A-Z0-9][A-Z0-9_-]{0,63}\z/', $sku)
            || !preg_match('/\A[A-Z0-9][A-Z0-9_-]{0,63}\z/', $warehouse)
            || !preg_match('/\A[1-9][0-9]{0,6}\z/', $quantity) || (int) $quantity > 1000000) {
            reply(400, ['code' => 'invalid_input']);
        }
    }
    $url = getenv('NETOPENX_PREVIEW_FIXTURE_URL');
    if (!is_string($url)
        || !preg_match('~\Ahttp://127\.0\.0\.1:([1-9][0-9]{0,4})\z~', $url, $port)
        || (int) $port[1] > 65535 || (int) $port[1] === (int) $_SERVER['SERVER_PORT']
        || !extension_loaded('curl')) {
        reply(503, ['code' => 'upstream_unavailable']);
    }

    spl_autoload_register(static function (string $class): void {
        if (preg_match('/\AKefyusuf\\\\NetOpenX\\\\([A-Z][A-Za-z0-9]*)\z/', $class, $m)) {
            require_once __DIR__.'/../../src/'.$m[1].'.php';
        }
    });

    try {
        $client = new MockReadClient($url, 'local-read-demo');
        $context = DemoDealerContext::fromTrustedSubject('MEMBER-'.$dealer);
        if ($kind === 'profile') {
            $profile = $client->dealerProfile($context)->jsonSerialize();
            reply(200, array_intersect_key($profile, array_flip([
                'dealer_id', 'account_code', 'display_name', 'active', 'payment_terms_code',
            ])));
        }
        $view = (new MockOrderPreview($client))->assess($context, $sku, (int) $quantity, $warehouse);
        foreach (['gross_minor', 'available_credit_minor'] as $field) {
            if (array_key_exists($field, $view)) {
                $view[$field] = (string) $view[$field];
            }
        }
        reply(200, $view);
    } catch (ReadFailure) {
        reply(503, ['code' => 'upstream_unavailable']);
    }
}
