<?php
declare(strict_types=1);

namespace Kefyusuf\NetOpenX;

use PDO;
use PDOException;

/** SQLite attempt ledger for the explicit local simulation only. */
final class MockOrderAdmission
{
    private PDO $db;
    private string $scope;

    public function __construct(
        private readonly MockReadClient $client, private readonly DemoDealerContext $dealer, string $ledger,
        private readonly string $instance,
    ) {
        if ($ledger === '' || str_contains($ledger, "\0") || $ledger === ':memory:'
            || str_starts_with($ledger, 'file:') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            throw new ReadFailure('invalid_config');
        }
        $this->scope = hash('sha256', $instance.'|'.$dealer->dealerId.'|'.$dealer->accountCode);
        try {
            $this->db = new PDO('sqlite:'.$ledger);
            $this->db->exec('PRAGMA busy_timeout = 5000');
            $this->db->exec('CREATE TABLE IF NOT EXISTS attempts (
                scope TEXT NOT NULL, reference TEXT NOT NULL, digest TEXT NOT NULL, result TEXT,
                PRIMARY KEY(scope, reference)
            )');
        } catch (PDOException) {
            throw new ReadFailure('invalid_config');
        }
    }

    public function submit(array $order, string $scenario): array
    {
        $reference = $order['reference'];
        $digest = hash('sha256', json_encode($order, JSON_THROW_ON_ERROR));
        $claim = $this->db->prepare('INSERT INTO attempts VALUES (?, ?, ?, NULL)
            ON CONFLICT(scope, reference) DO NOTHING');
        $claim->execute([$this->scope, $reference, $digest]);
        if ($claim->rowCount() !== 1) {
            $saved = $this->stored($reference);
            if (!hash_equals($saved['digest'], $digest)) {
                return ['status' => 'conflict', 'reason' => 'reference_reused'];
            }

            return self::savedResult($saved);
        }
        try {
            $raw = $this->client->sendMockOrder($this->dealer, $this->instance, $order, $scenario);
            $result = $this->outcome($raw, $reference, $digest);
        } catch (ReadFailure) {
            return ['status' => 'unknown', 'reason' => 'reconcile_required'];
        }

        return $this->record($reference, $result);
    }

    public function reconcile(string $reference): array
    {
        $saved = $this->stored($reference);
        if ($saved === null) {
            return ['status' => 'no_local_record'];
        }
        if ($saved['result'] !== null) {
            return self::savedResult($saved);
        }
        try {
            $raw = $this->client->lookupMockOrder($this->dealer, $reference);
            $result = $this->outcome($raw, $reference, $saved['digest']);
        } catch (ReadFailure) {
            return ['status' => 'unknown', 'reason' => 'reconcile_required'];
        }

        return $this->record($reference, $result);
    }

    private function outcome(array $raw, string $reference, string $digest): array
    {
        $this->dealer->checkScope($raw);
        $outcome = $raw['outcome'] ?? null;
        $reason = $raw['reason'] ?? null;
        if (($raw['instance'] ?? null) !== $this->instance || ($raw['reference'] ?? null) !== $reference
            || ($raw['digest'] ?? null) !== $digest || !is_string($reason)
            || !in_array($outcome, ['accepted', 'denied', 'review_required', 'conflict'], true)) {
            throw new ReadFailure('invalid_response');
        }
        $document = $raw['document'] ?? null;
        if ($outcome === 'accepted' && (!is_string($document) || !preg_match('/\ASIM-[a-f0-9]{16}\z/', $document))) {
            throw new ReadFailure('invalid_response');
        }

        return $outcome === 'accepted' ? ['status' => $outcome, 'document' => $document]
            : ['status' => $outcome, 'reason' => $reason];
    }

    private function stored(string $reference): ?array
    {
        $read = $this->db->prepare('SELECT digest, result FROM attempts WHERE scope=? AND reference=?');
        $read->execute([$this->scope, $reference]);
        $row = $read->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    private function record(string $reference, array $result): array
    {
        $update = $this->db->prepare('UPDATE attempts SET result=? WHERE scope=? AND reference=? AND result IS NULL');
        $update->execute([json_encode($result, JSON_THROW_ON_ERROR), $this->scope, $reference]);

        return self::savedResult($this->stored($reference));
    }

    private static function savedResult(array $row): array
    {
        return $row['result'] === null ? ['status' => 'unknown', 'reason' => 'reconcile_required']
            : json_decode($row['result'], true, flags: JSON_THROW_ON_ERROR);
    }
}
