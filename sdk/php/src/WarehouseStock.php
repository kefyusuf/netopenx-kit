<?php
declare(strict_types=1);

namespace Kefyusuf\NetOpenX;

use DateTimeImmutable;
use DateTimeZone;

/** A fresh stock observation under the mock's deliberately simple sale policy. */
final readonly class WarehouseStock implements \JsonSerializable
{
    private const MAX_AGE_SECONDS = 300;
    private const FUTURE_SKEW_SECONDS = 5;
    private const UTC_FORMAT = 'Y-m-d\TH:i:s\Z';

    private function __construct(
        public string $code,
        public string $company,
        public string $branch,
        public string $warehouse,
        public string $physical,
        public string $reserved,
        public string $sellable,
        public string $observedAt,
    ) {}

    public static function fromMock(
        array $data, string $code, string $company, string $branch, string $warehouse, int $now,
    ): self {
        foreach (compact('code', 'company', 'branch', 'warehouse') as $field => $expected) {
            if (($data[$field] ?? null) !== $expected) {
                throw new ReadFailure('invalid_response');
            }
        }

        $observedAt = $data['observed_at'] ?? null;
        if (!is_string($observedAt)
            || !preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z\z/', $observedAt)) {
            throw new ReadFailure('invalid_response');
        }
        $time = DateTimeImmutable::createFromFormat('!'.self::UTC_FORMAT, $observedAt, new DateTimeZone('UTC'));
        if ($time === false || $time->format(self::UTC_FORMAT) !== $observedAt
            || $time->getTimestamp() > $now + self::FUTURE_SKEW_SECONDS) {
            throw new ReadFailure('invalid_response');
        }

        $physical = self::millis($data['physical'] ?? null, true);
        $reserved = self::millis($data['reserved'] ?? null, false);
        if ($time->getTimestamp() < $now - self::MAX_AGE_SECONDS) {
            throw new ReadFailure('stale');
        }

        return new self(
            $code, $company, $branch, $warehouse, self::decimal($physical), self::decimal($reserved),
            self::decimal(max(0, $physical - $reserved)), $observedAt,
        );
    }

    /** Fixed scale; 5 integer digits keep even the maximum intermediate below PHP_INT_MAX on 32-bit. */
    private static function millis(mixed $value, bool $signed): int
    {
        if (!is_string($value)
            || !preg_match('/\A(-?)(0|[1-9][0-9]{0,4})\.([0-9]{3})\z/', $value, $parts)
            || (!$signed && $parts[1] === '-')) {
            throw new ReadFailure('invalid_response');
        }

        return ($parts[1] === '-' ? -1 : 1) * ((int) $parts[2] * 1000 + (int) $parts[3]);
    }

    private static function decimal(int $milli): string
    {
        $magnitude = abs($milli);

        return ($milli < 0 ? '-' : '').intdiv($magnitude, 1000).'.'.str_pad((string) ($magnitude % 1000), 3, '0', STR_PAD_LEFT);
    }

    public function jsonSerialize(): array
    {
        return [
            'code' => $this->code, 'company' => $this->company, 'branch' => $this->branch,
            'warehouse' => $this->warehouse, 'physical' => $this->physical, 'reserved' => $this->reserved,
            'sellable' => $this->sellable, 'observed_at' => $this->observedAt,
        ];
    }
}
