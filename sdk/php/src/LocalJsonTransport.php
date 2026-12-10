<?php
declare(strict_types=1);

namespace Kefyusuf\NetOpenX;

/** @internal Only for loopback synthetic fixture clients. */
final readonly class LocalJsonTransport
{
    public function __construct(private string $baseUrl, private string $token, private bool $simulation = false)
    {
        if (!preg_match('~\Ahttp://127\.0\.0\.1:([1-9][0-9]{0,4})\z~', $baseUrl, $p)
            || (int) $p[1] > 65535
            || ($simulation ? !in_array($token, ['demo-a', 'demo-b'], true)
                : !preg_match('/\A[A-Za-z0-9_-]{0,64}\z/', $token))) {
            throw new ReadFailure('invalid_config');
        }
    }

    public function request(string $path, bool $authenticated = true, ?array $submission = null): array
    {
        if (!str_starts_with($path, '/v1/') || ($submission !== null
            && (!$this->simulation || $path !== '/v1/simulation/orders'))) {
            throw new ReadFailure('invalid_input');
        }
        $handle = curl_init($this->baseUrl.$path);
        if ($handle === false) {
            throw new ReadFailure('unreachable');
        }
        $headers = ['Accept: application/json'];
        if ($authenticated && $this->token !== '') {
            $headers[] = 'Authorization: Bearer '.$this->token;
        }
        $method = [CURLOPT_HTTPGET => true];
        if ($submission !== null) {
            $headers[] = 'Content-Type: application/json';
            $method = [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($submission, JSON_THROW_ON_ERROR)];
        }
        $raw = '';
        $oversize = false;
        $limit = $this->simulation ? 4096 : 16384;
        curl_setopt_array($handle, $method + [
            CURLOPT_HTTPHEADER => $headers, CURLOPT_PROXY => '', CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT_MS => 450, CURLOPT_TIMEOUT_MS => $this->simulation ? 3000 : 1500,
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$raw, &$oversize, $limit): int {
                if (strlen($raw) + strlen($chunk) > $limit) {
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
            $errors = [400 => 'invalid_input', 401 => 'unauthenticated', 404 => 'not_found', 503 => 'upstream_unavailable'];
            if ($this->simulation) {
                $errors += [405 => 'method_not_allowed', 413 => 'payload_too_large', 415 => 'unsupported_media_type'];
            }
            $expected = $errors[$status] ?? null;
            throw new ReadFailure($expected !== null && $body === ['code' => $expected] ? $expected : 'invalid_response');
        }
        return $body;
    }
}
