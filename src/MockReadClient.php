<?php
declare(strict_types=1);

namespace Kefyusuf\NetOpenX;

/** Local contract-learning fixture, deliberately not a production NetOpenX client. */
final readonly class MockReadClient
{
    public function __construct(private string $baseUrl, private string $fixtureToken)
    {
        if (! preg_match('~\Ahttp://127\.0\.0\.1:([0-9]{1,5})\z~', $baseUrl, $parts)
            || (int) $parts[1] < 1 || (int) $parts[1] > 65535
            || ! preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $fixtureToken)) {
            throw new ReadFailure('invalid_config');
        }
    }

    public function check(): array
    {
        $checks = ['reachability' => 'skipped', 'version' => 'skipped', 'mock_protected_read' => 'skipped'];
        $step = 'reachability';
        try {
            if (($this->request('/api/v2/public/Ping', false)['ping'] ?? null) !== 'pong') {
                throw new ReadFailure('invalid_response');
            }
            $checks[$step] = 'ok';
            $step = 'version';
            $version = $this->request('/api/v2/public/Version', false)['version'] ?? null;
            if (! is_string($version) || $version === '') {
                throw new ReadFailure('invalid_response');
            }
            $checks[$step] = 'ok';
            $step = 'mock_protected_read';
            $this->item('DEMO-SKU');
            $checks[$step] = 'ok';

            return ['status' => 'ok', 'checks' => $checks, 'version' => $version];
        } catch (ReadFailure $failure) {
            $checks[$step] = $failure->kind;

            return ['status' => $failure->kind, 'checks' => $checks];
        }
    }

    public function item(string $code): Record
    {
        return $this->record('Items', $code);
    }

    public function account(string $code): Record
    {
        return $this->record('ARPs', $code);
    }

    public function catalogItem(string $code): CatalogItem
    {
        self::validateKey($code);
        $data = $this->request('/api/v2/Items/'.rawurlencode($code), true)['record'] ?? null;
        if (!is_array($data)) {
            throw new ReadFailure('invalid_response');
        }

        return CatalogItem::fromMock($data, $code);
    }

    public function warehouseStock(string $code, string $company, string $branch, string $warehouse): WarehouseStock
    {
        $scope = compact('code', 'company', 'branch', 'warehouse');
        foreach ($scope as $key) {
            self::validateKey($key);
        }
        $query = http_build_query($scope, '', '&', PHP_QUERY_RFC3986);
        $data = $this->request('/demo/warehouse-availability?'.$query, true)['stock'] ?? null;
        if (!is_array($data)) {
            throw new ReadFailure('invalid_response');
        }

        return WarehouseStock::fromMock($data, $code, $company, $branch, $warehouse, time());
    }

    public function dealerProfile(DemoDealerContext $dealer): DealerPayload
    {
        $data = $this->request('/demo/dealer/profile', true, $dealer->fixtureToken())['dealer'] ?? null;
        if (!is_array($data)) {
            throw new ReadFailure('invalid_response');
        }

        return DealerPayload::profile($data, $dealer);
    }

    public function dealerPrice(DemoDealerContext $dealer, string $sku, int $quantity): DealerPayload
    {
        self::validateKey($sku);
        if ($quantity < 1 || $quantity > 1000000) {
            throw new ReadFailure('invalid_input');
        }
        $query = http_build_query(compact('sku', 'quantity'), '', '&', PHP_QUERY_RFC3986);
        $data = $this->request('/demo/dealer/quote?'.$query, true, $dealer->fixtureToken())['quote'] ?? null;
        if (!is_array($data)) {
            throw new ReadFailure('invalid_response');
        }

        return DealerPayload::quote($data, $dealer, $sku, $quantity, time());
    }

    public function dealerRisk(DemoDealerContext $dealer): DemoRiskSnapshot
    {
        $data = $this->request('/demo/dealer/risk', true, $dealer->fixtureToken())['risk'] ?? null;
        if (!is_array($data)) {
            throw new ReadFailure('invalid_response');
        }

        return DemoRiskSnapshot::fromMock($data, $dealer, time());
    }

    public function mockAdmissionInstance(DemoDealerContext $dealer): string
    {
        $data = $this->request('/demo/admission/capability', true, $dealer->fixtureToken());
        if (($data['admission'] ?? null) !== 'sqlite-v1' || !is_string($data['instance'] ?? null)
            || !preg_match('/\\A[a-f0-9]{32}\\z/', $data['instance'])) {
            throw new ReadFailure('invalid_response');
        }

        return $data['instance'];
    }

    public function sendMockOrder(DemoDealerContext $dealer, string $instance, array $order, string $scenario): array
    {
        $result = $this->request('/demo/admission/orders', true, $dealer->fixtureToken(), compact('order', 'instance', 'scenario'));

        return is_array($result['order'] ?? null) ? $result['order'] : throw new ReadFailure('invalid_response');
    }

    public function lookupMockOrder(DemoDealerContext $dealer, string $reference): array
    {
        $result = $this->request('/demo/admission/orders/'.rawurlencode($reference), true, $dealer->fixtureToken());

        return is_array($result['order'] ?? null) ? $result['order'] : throw new ReadFailure('invalid_response');
    }

    private static function validateKey(string $key): void
    {
        if (!preg_match('/\\A[A-Z0-9][A-Z0-9_-]{0,63}\\z/', $key)) {
            throw new ReadFailure('invalid_input');
        }
    }

    private function record(string $resource, string $code): Record
    {
        if (! preg_match('/\A[A-Z0-9][A-Z0-9_-]{0,63}\z/', $code)) {
            throw new ReadFailure('invalid_input');
        }
        $record = $this->request('/api/v2/'.$resource.'/'.rawurlencode($code), true)['record'] ?? null;
        if (! is_array($record) || ($record['code'] ?? null) !== $code
            || ! is_string($record['name'] ?? null) || $record['name'] === '') {
            throw new ReadFailure('invalid_response');
        }

        return new Record($record['code'], $record['name']);
    }

    private function request(string $path, bool $authorized, ?string $overrideToken = null, ?array $post = null): array
    {
        $curl = curl_init($this->baseUrl.$path);
        if ($curl === false) {
            throw new ReadFailure('unreachable');
        }
        $headers = ['Accept: application/json'];
        if ($authorized) {
            $headers[] = 'Authorization: Bearer '.($overrideToken ?? $this->fixtureToken);
        }
        if ($post !== null) {
            $headers[] = 'Content-Type: application/json';
            $headers[] = 'X-Netopenx-Simulation: sqlite-v1';
        }
        $body = '';
        $tooBig = false;
        $method = $post === null ? [CURLOPT_HTTPGET => true] : [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($post, JSON_THROW_ON_ERROR),
        ];
        curl_setopt_array($curl, $method + [
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT_MS => 500,
            CURLOPT_TIMEOUT_MS => 1000,
            CURLOPT_PROXY => '',
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body, &$tooBig): int {
                if (strlen($body) + strlen($chunk) > 65536) {
                    $tooBig = true;

                    return 0;
                }
                $body .= $chunk;

                return strlen($chunk);
            },
        ]);
        if (curl_exec($curl) === false) {
            throw new ReadFailure(match (true) {
                $tooBig => 'invalid_response',
                curl_errno($curl) === CURLE_OPERATION_TIMEDOUT => 'timeout',
                default => 'unreachable',
            });
        }
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if ($status !== 200) {
            throw new ReadFailure(match ($status) {
                401 => 'unauthorized',
                403 => 'forbidden',
                404 => 'not_found',
                default => $status >= 500 ? 'unavailable' : 'invalid_response',
            });
        }

        try {
            $decoded = json_decode($body, true, 12, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new ReadFailure('invalid_response');
        }
        if (! is_array($decoded) || ($decoded['mock'] ?? null) !== true) {
            throw new ReadFailure('invalid_response');
        }

        return $decoded;
    }
}
