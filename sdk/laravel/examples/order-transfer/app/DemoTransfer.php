<?php

declare(strict_types=1);

namespace App;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use PDO;

final class DemoTransfer
{
    private PDO $db;

    public function __construct(string $database, private readonly string $baseUrl)
    {
        if (! preg_match('~\Ahttp://127\.0\.0\.1:([0-9]{1,5})\z~', $baseUrl, $port)
            || (int) $port[1] < 1 || (int) $port[1] > 65535) {
            throw new InvalidArgumentException('Demo URL must be http://127.0.0.1:<port>.');
        }

        $this->db = new PDO('sqlite:'.$database);
        $this->db->exec('PRAGMA busy_timeout = 5000');
        $this->db->exec('CREATE TABLE IF NOT EXISTS transfers (
            order_id TEXT PRIMARY KEY, fingerprint TEXT NOT NULL,
            status TEXT NOT NULL, document TEXT, error_field TEXT
        )');
    }

    public static function order(array $input): array
    {
        $order = [
            'order_id' => self::code($input['order_id'] ?? null, 'order_id'),
            'customer_code' => self::code($input['customer_code'] ?? null, 'customer_code'),
            'lines' => [],
        ];
        $lines = $input['lines'] ?? null;
        if (! is_array($lines) || ! array_is_list($lines) || count($lines) < 1 || count($lines) > 50) {
            throw new InvalidArgumentException('lines');
        }
        foreach ($lines as $i => $line) {
            $quantity = $line['quantity'] ?? null;
            $price = $line['unit_price_kurus'] ?? null;
            if (! is_int($quantity) || $quantity < 1 || $quantity > 1000000) {
                throw new InvalidArgumentException("lines.$i.quantity");
            }
            if (! is_int($price) || $price < 0 || $price > 1000000000) {
                throw new InvalidArgumentException("lines.$i.unit_price_kurus");
            }
            $order['lines'][] = [
                'sku' => self::code($line['sku'] ?? null, "lines.$i.sku"),
                'quantity' => $quantity,
                'unit_price_kurus' => $price,
            ];
        }

        return $order;
    }

    public static function code(mixed $value, string $field): string
    {
        if (! is_string($value) || ! preg_match('/\A[A-Z0-9][A-Z0-9_-]{0,63}\z/', $value)) {
            throw new InvalidArgumentException($field);
        }

        return $value;
    }

    public function submit(array $order, string $scenario): array
    {
        $id = $order['order_id'];
        $hash = hash('sha256', json_encode($order, JSON_THROW_ON_ERROR));
        if ($row = $this->row($id)) {
            return $this->existing($row, $hash);
        }

        try {
            $token = $this->token();
        } catch (ConnectionException) {
            return ['status' => 'not_sent', 'reason' => 'mock_unreachable'];
        }
        if ($token === null) {
            return ['status' => 'not_sent', 'reason' => 'mock_auth_failed'];
        }

        // Persist an exclusive claim before sending. A crashed process leaves a
        // blocked record; submit never assumes that an interrupted write failed.
        $claim = $this->db->prepare("INSERT INTO transfers (order_id, fingerprint, status)
            VALUES (?, ?, 'sending') ON CONFLICT(order_id) DO NOTHING");
        $claim->execute([$id, $hash]);
        if ($claim->rowCount() !== 1) {
            return $this->existing($this->row($id), $hash);
        }

        try {
            $response = $this->http()->withToken($token)->withHeaders(['X-Demo-Scenario' => $scenario])
                ->post('/api/v2/ItemSlips', ['demo_order' => $order, 'demo_fingerprint' => $hash]);
        } catch (ConnectionException) {
            return $this->unknown($id);
        }
        if ($response->status() === 422 && is_string($response->json('field'))) {
            $field = $response->json('field');
            $update = $this->db->prepare("UPDATE transfers SET status = 'rejected', error_field = ?
                WHERE order_id = ? AND status = 'sending'");
            $update->execute([$field, $id]);

            return ['status' => 'rejected', 'field' => $field];
        }
        if ($response->status() !== 201 || ! $this->documentMatches($response, $id, $hash)) {
            return $this->unknown($id);
        }
        $document = $response->json('document');
        $this->confirm($id, $document);

        return ['status' => 'sent', 'document' => $document];
    }

    public function reconcile(string $id): array
    {
        $row = $this->row($id);
        if ($row === null) {
            return ['status' => 'no_local_record'];
        }
        if (in_array($row['status'], ['sent', 'rejected'], true)) {
            return $this->existing($row, $row['fingerprint']);
        }
        try {
            $token = $this->token();
            if ($token === null) {
                return ['status' => 'unknown'];
            }
            $response = $this->http()->withToken($token)->get('/demo/orders/'.rawurlencode($id));
        } catch (ConnectionException) {
            return ['status' => 'unknown'];
        }
        // Absence, malformed content, or disagreement cannot authorize a resend.
        if (! $response->ok() || ! $this->documentMatches($response, $id, $row['fingerprint'])) {
            return ['status' => 'unknown'];
        }
        $document = $response->json('document');
        $this->confirm($id, $document);

        return ['status' => 'reconciled', 'document' => $document];
    }

    private function http(): \Illuminate\Http\Client\PendingRequest
    {
        return Http::baseUrl($this->baseUrl)->acceptJson()->connectTimeout(1)->timeout(1)
            ->withOptions(['allow_redirects' => false, 'proxy' => '']);
    }

    private function token(): ?string
    {
        $response = $this->http()->asForm()->post('/api/v2/token', ['grant_type' => 'mock_demo']);
        $token = $response->json('access_token');

        return $response->ok() && $token === 'local-demo-token-not-a-secret' ? $token : null;
    }

    private function row(string $id): ?array
    {
        $query = $this->db->prepare('SELECT * FROM transfers WHERE order_id = ?');
        $query->execute([$id]);
        $row = $query->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    private function existing(array $row, string $hash): array
    {
        if (! hash_equals($row['fingerprint'], $hash)) {
            return ['status' => 'conflict'];
        }

        return match ($row['status']) {
            'sent' => ['status' => 'replayed', 'document' => $row['document']],
            'rejected' => ['status' => 'rejected', 'field' => $row['error_field']],
            default => ['status' => 'unknown'],
        };
    }

    private function documentMatches(Response $response, string $id, string $hash): bool
    {
        $document = $response->json('document');
        $fingerprint = $response->json('fingerprint');

        return is_string($document) && preg_match('/\AMOCK-[0-9]+\z/', $document)
            && is_string($fingerprint) && hash_equals($hash, $fingerprint)
            && $response->json('order_id') === $id;
    }

    private function unknown(string $id): array
    {
        $stmt = $this->db->prepare("UPDATE transfers SET status = 'unknown' WHERE order_id = ? AND status = 'sending'");
        $stmt->execute([$id]);
        $row = $this->row($id);

        return $this->existing($row, $row['fingerprint']);
    }

    private function confirm(string $id, string $document): void
    {
        $stmt = $this->db->prepare("UPDATE transfers SET status = 'sent', document = ?
            WHERE order_id = ? AND status IN ('sending', 'unknown')");
        $stmt->execute([$document, $id]);
    }
}
