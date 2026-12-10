<?php
declare(strict_types=1);

namespace Kefyusuf\NetOpenX;

/** Loopback-only HTTP consumer of the demo gateway. */
final readonly class LocalGatewayClient
{
    public function __construct(private string $baseUrl, private string $token = '')
    {
        if (!preg_match('~\Ahttp://127\.0\.0\.1:([1-9][0-9]{0,4})\z~', $baseUrl, $p)
            || (int) $p[1] > 65535 || !preg_match('/\A[A-Za-z0-9_-]{0,64}\z/', $token)) {
            throw new ReadFailure('invalid_config');
        }
    }

    public function health(): array
    {
        $body = $this->get('/v1/health', false);
        if (count($body) !== 2 || ($body['status'] ?? null) !== 'ok' || ($body['component'] ?? null) !== 'gateway') {
            throw new ReadFailure('invalid_response');
        }
        return $body;
    }

    public function stock(string $sku, string $warehouse): array
    {
        if (!self::code($sku) || !self::code($warehouse)) {
            throw new ReadFailure('invalid_input');
        }
        $body = $this->get("/v1/catalog/items/$sku/warehouses/$warehouse/stock", true);
        if (count($body) !== 5 || ($body['sku'] ?? null) !== $sku || ($body['warehouse'] ?? null) !== $warehouse
            || !self::code($body['unit'] ?? null)
            || !is_string($body['available_quantity'] ?? null)
            || !preg_match('/\A(?:0|[1-9][0-9]{0,17})\.[0-9]{3}\z/', $body['available_quantity'])
            || !is_string($body['observed_at'] ?? null)
            || !preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z\z/', $body['observed_at'])) {
            throw new ReadFailure('invalid_response');
        }
        $timestamp = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $body['observed_at'], new \DateTimeZone('UTC'));
        if ($timestamp === false || $timestamp->format('Y-m-d\TH:i:s\Z') !== $body['observed_at']) {
            throw new ReadFailure('invalid_response');
        }
        return $body;
    }

    private static function code(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[A-Z0-9][A-Z0-9_-]{0,63}\z/', $value) === 1;
    }

    private function get(string $path, bool $protected): array
    {
        $handle = curl_init($this->baseUrl.$path);
        if ($handle === false) {
            throw new ReadFailure('unreachable');
        }
        $headers = ['Accept: application/json'];
        if ($protected && $this->token !== '') {
            $headers[] = 'Authorization: Bearer '.$this->token;
        }
        $raw = '';
        $oversize = false;
        curl_setopt_array($handle, [
            CURLOPT_HTTPGET => true, CURLOPT_HTTPHEADER => $headers, CURLOPT_PROXY => '',
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT_MS => 450, CURLOPT_TIMEOUT_MS => 1500,
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$raw, &$oversize): int {
                if (strlen($raw) + strlen($chunk) > 16384) {
                    $oversize = true;
                    return 0;
                }
                $raw .= $chunk;
                return strlen($chunk);
            },
        ]);
        if (curl_exec($handle) === false) {
            throw new ReadFailure($oversize ? 'invalid_response' : 'unreachable');
        }
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $media = strtolower(trim(explode(';', (string) curl_getinfo($handle, CURLINFO_CONTENT_TYPE), 2)[0]));
        if ($media !== 'application/json') {
            throw new ReadFailure('invalid_response');
        }
        try {
            $body = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new ReadFailure('invalid_response');
        }
        if (!is_array($body) || array_is_list($body)) {
            throw new ReadFailure('invalid_response');
        }
        if ($status !== 200) {
            $expected = [400 => 'invalid_input', 401 => 'unauthenticated', 404 => 'not_found', 503 => 'upstream_unavailable'][$status] ?? null;
            throw new ReadFailure($expected !== null && $body === ['code' => $expected] ? $expected : 'invalid_response');
        }
        return $body;
    }
}
