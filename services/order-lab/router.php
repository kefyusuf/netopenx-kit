<?php
declare(strict_types=1);

use Kefyusuf\NetOpenX\DemoDealerContext;
use Kefyusuf\NetOpenX\MockOrderAdmission;
use Kefyusuf\NetOpenX\MockReadClient;
use Kefyusuf\NetOpenX\ReadFailure;

function reply(int $status, array $body): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($body, JSON_THROW_ON_ERROR);
    exit;
}

function orderCode(mixed $value): bool
{
    return is_string($value) && preg_match('/\A[A-Z0-9][A-Z0-9_-]{0,63}\z/', $value) === 1;
}

// Synthetic writes are accessible only through a separately started loopback listener.
if (PHP_SAPI !== 'cli-server' || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1'
    || !preg_match('/\A127\.0\.0\.1:([1-9][0-9]{0,4})\z/', $_SERVER['HTTP_HOST'] ?? '', $host)
    || (int) $host[1] !== (int) $_SERVER['SERVER_PORT']) {
    reply(404, ['code' => 'not_found']);
}
$path = $_SERVER['REQUEST_URI'] ?? '';
$submit = $path === '/v1/simulation/orders';
if (!$submit && !preg_match('~\A/v1/simulation/orders/([A-Z0-9][A-Z0-9_-]{0,63})\z~', $path, $parts)) {
    reply(404, ['code' => 'not_found']);
}
$allow = $submit ? 'POST' : 'GET';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== $allow) {
    header('Allow: '.$allow);
    reply(405, ['code' => 'method_not_allowed']);
}
$subject = match ($_SERVER['HTTP_AUTHORIZATION'] ?? '') {
    'Bearer demo-a' => 'MEMBER-A',
    'Bearer demo-b' => 'MEMBER-B',
    default => null,
};
if ($subject === null) {
    reply(401, ['code' => 'unauthenticated']);
}
$url = getenv('NETOPENX_ORDER_LAB_FIXTURE_URL');
$dir = getenv('NETOPENX_ORDER_LAB_STATE_DIR');
if (getenv('NETOPENX_ORDER_LAB_ENABLED') !== '1'
    || !is_string($url) || !preg_match('~\Ahttp://127\.0\.0\.1:([1-9][0-9]{0,4})\z~', $url, $port)
    || (int) $port[1] > 65535 || (int) $port[1] === (int) $_SERVER['SERVER_PORT']
    || !is_string($dir) || $dir === '' || !is_dir($dir) || !is_writable($dir) || ($dir = realpath($dir)) === false
    || !extension_loaded('curl') || !extension_loaded('pdo_sqlite')) {
    reply(503, ['code' => 'upstream_unavailable']);
}
$ledger = $dir.DIRECTORY_SEPARATOR.'attempts.sqlite';
if (is_link($ledger) || (file_exists($ledger) && !is_file($ledger))) {
    reply(503, ['code' => 'upstream_unavailable']);
}
if ($submit) {
    if (strtolower($_SERVER['CONTENT_TYPE'] ?? '') !== 'application/json') {
        reply(415, ['code' => 'unsupported_media_type']);
    }
    $raw = file_get_contents('php://input', false, null, 0, 4097);
    if (!is_string($raw) || strlen($raw) > 4096) {
        reply(413, ['code' => 'payload_too_large']);
    }
    try {
        $data = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        reply(400, ['code' => 'invalid_input']);
    }
    if (!is_array($data) || count($data) !== 4 || !orderCode($data['reference'] ?? null)
        || !orderCode($data['sku'] ?? null) || !orderCode($data['warehouse'] ?? null)
        || !is_int($data['quantity'] ?? null) || $data['quantity'] < 1 || $data['quantity'] > 1000) {
        reply(400, ['code' => 'invalid_input']);
    }
}
spl_autoload_register(static function (string $class): void {
    if (preg_match('/\AKefyusuf\\\\NetOpenX\\\\([A-Z][A-Za-z0-9]*)\z/', $class, $m)) {
        require_once __DIR__.'/../../src/'.$m[1].'.php';
    }
});
try {
    $client = new MockReadClient($url, 'local-read-demo');
    $dealer = DemoDealerContext::fromTrustedSubject($subject);
    $admission = new MockOrderAdmission($client, $dealer, $ledger, $client->mockAdmissionInstance($dealer));
} catch (ReadFailure) {
    // No order POST has been attempted during an unsuccessful bootstrap.
    reply(503, ['code' => 'upstream_unavailable']);
}
if ($submit) {
    // Canonical field order is shared with PHP/Laravel submission and replay.
    $order = [
        'reference' => $data['reference'], 'sku' => $data['sku'],
        'quantity' => $data['quantity'], 'warehouse' => $data['warehouse'],
    ];
    reply(200, $admission->submit($order, 'normal'));
}
reply(200, $admission->reconcile($parts[1]));
