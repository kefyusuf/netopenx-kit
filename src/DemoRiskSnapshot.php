<?php
declare(strict_types=1);

namespace Kefyusuf\NetOpenX;

use DateTimeImmutable;
use DateTimeZone;

final readonly class DemoRiskSnapshot
{
    public const POLICY_VERSION = 'demo-risk-v1';
    private const MAX_AGE_SECONDS = 30;
    private const UTC_FORMAT = 'Y-m-d\TH:i:s\Z';

    private function __construct(
        private int $limit,
        private int $exposure,
        private int $pending,
        public string $policy,
    ) {}

    public static function fromMock(array $data, DemoDealerContext $dealer, int $now): self
    {
        $dealer->checkScope($data);
        $policy = $data['policy'] ?? null;
        if (($data['currency'] ?? null) !== 'TRY' || !in_array($policy, ['block', 'review'], true)) {
            throw new ReadFailure('invalid_response');
        }
        foreach (['limit_minor', 'exposure_minor', 'pending_minor'] as $field) {
            if (!is_int($data[$field] ?? null) || $data[$field] < 0 || $data[$field] > 1000000000) {
                throw new ReadFailure('invalid_response');
            }
        }
        $value = $data['observed_at'] ?? null;
        if (!is_string($value)
            || !preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z\z/', $value)) {
            throw new ReadFailure('invalid_response');
        }
        $date = DateTimeImmutable::createFromFormat('!'.self::UTC_FORMAT, $value, new DateTimeZone('UTC'));
        if ($date === false || $date->format(self::UTC_FORMAT) !== $value || $date->getTimestamp() > $now + 5) {
            throw new ReadFailure('invalid_response');
        }
        if ($date->getTimestamp() < $now - self::MAX_AGE_SECONDS) {
            throw new ReadFailure('stale');
        }

        return new self($data['limit_minor'], $data['exposure_minor'], $data['pending_minor'], $policy);
    }

    /** Signed to preserve a currently overdrawn account, even for a zero-value order. */
    public function remainingMinor(): int
    {
        return $this->limit - $this->exposure - $this->pending;
    }
}
