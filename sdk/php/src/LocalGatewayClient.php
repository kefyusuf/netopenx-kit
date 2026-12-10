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

    public function product(string $sku): array
    {
        if (!self::code($sku)) {
            throw new ReadFailure('invalid_input');
        }
        $body = $this->get("/v1/catalog/items/$sku", true);
        if (count($body) !== 6 || ($body['sku'] ?? null) !== $sku || !self::text($body['name'] ?? null)
            || !array_key_exists('barcode', $body)
            || ($body['barcode'] !== null && (!is_string($body['barcode']) || !preg_match('/\A[0-9]{1,32}\z/', $body['barcode'])))
            || !self::code($body['unit'] ?? null) || !is_bool($body['active'] ?? null)
            || !(($body['attributes'] ?? null) instanceof \stdClass) || count((array) $body['attributes']) > 16) {
            throw new ReadFailure('invalid_response');
        }
        foreach ((array) $body['attributes'] as $key => $value) {
            if (!is_string($key) || !preg_match('/\A[a-z][a-z0-9_-]{0,31}\z/', $key) || !self::text($value)) {
                throw new ReadFailure('invalid_response');
            }
        }
        return $body;
    }

    public function price(string $sku, int $quantity): array
    {
        if (!self::code($sku) || $quantity < 1 || $quantity > 1000000) {
            throw new ReadFailure('invalid_input');
        }
        $body = $this->get("/v1/catalog/items/$sku/price/$quantity", true);
        $minimum = $body['min_quantity'] ?? null;
        $amount = $body['unit_price_minor'] ?? null;
        $vat = $body['vat_basis_points'] ?? null;
        $currency = $body['currency'] ?? null;
        $effective = $body['effective_at'] ?? null;
        $until = $body['valid_until'] ?? null;
        if (count($body) !== 10 || ($body['sku'] ?? null) !== $sku || ($body['quantity'] ?? null) !== $quantity
            || !is_int($minimum) || $minimum < 1 || $minimum > $quantity || !self::code($body['unit'] ?? null)
            || !is_string($amount) || !preg_match('/\A(?:0|[1-9][0-9]{0,17})\z/', $amount)
            || !is_string($currency) || !preg_match('/\A[A-Z]{3}\z/', $currency)
            || !is_int($vat) || $vat < 0 || $vat > 10000 || !is_bool($body['vat_included'] ?? null)
            || !self::timestamp($effective) || !self::timestamp($until) || $effective >= $until) {
            throw new ReadFailure('invalid_response');
        }
        $now = gmdate('Y-m-d\TH:i:s\Z');
        if ($now < $effective || $now >= $until) {
            throw new ReadFailure('not_found');
        }
        return $body;
    }

    private static function text(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '' && strlen($value) <= 800 && preg_match('/\A.{1,200}\z/us', $value) === 1;
    }

    private static function timestamp(mixed $value): bool
    {
        if (!is_string($value) || !preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z\z/', $value)) {
            return false;
        }
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $value, new \DateTimeZone('UTC'));
        return $parsed !== false && $parsed->format('Y-m-d\TH:i:s\Z') === $value;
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
            $decoded = json_decode($raw, false, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new ReadFailure('invalid_response');
        }
        if (!$decoded instanceof \stdClass) {
            throw new ReadFailure('invalid_response');
        }
        $body = (array) $decoded;
        if ($status !== 200) {
            $expected = [400 => 'invalid_input', 401 => 'unauthenticated', 404 => 'not_found', 503 => 'upstream_unavailable'][$status] ?? null;
            throw new ReadFailure($expected !== null && $body === ['code' => $expected] ? $expected : 'invalid_response');
        }
        return $body;
    }
}
