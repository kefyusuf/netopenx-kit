<?php
declare(strict_types=1);

namespace Kefyusuf\NetOpenX;

use DateTimeImmutable;
use DateTimeZone;

/** Validated, allowlisted result fields. No credentials or arbitrary ERP fields are serialized. */
final readonly class DealerPayload implements \JsonSerializable
{
    private const UTC_FORMAT = 'Y-m-d\TH:i:s\Z';

    private function __construct(private array $view) {}

    public static function profile(array $data, DemoDealerContext $dealer): self
    {
        $scope = $dealer->checkScope($data);
        $name = self::text($data, 'display_name');
        $active = $data['active'] ?? null;
        if (!is_bool($active)) {
            throw new ReadFailure('invalid_response');
        }

        return new self([
            ...$scope, 'display_name' => $name, 'active' => $active,
            'price_list' => self::text($data, 'price_list'),
            'payment_terms_code' => self::text($data, 'payment_terms_code'),
        ]);
    }

    public static function quote(array $data, DemoDealerContext $dealer, string $sku, int $quantity, int $now): self
    {
        $scope = $dealer->checkScope($data);
        $minimum = $data['min_quantity'] ?? null;
        $price = $data['unit_price_minor'] ?? null;
        $vat = $data['vat_basis_points'] ?? null;
        $vatIncluded = $data['vat_included'] ?? null;
        // TRY / whole item counts are fixture constraints, not a NetOpenX generalization.
        if (($data['sku'] ?? null) !== $sku || ($data['quantity'] ?? null) !== $quantity
            || !is_int($minimum) || $minimum < 1 || $minimum > $quantity
            || !is_int($price) || $price < 0 || !is_int($vat) || $vat < 0 || $vat > 10000
            || !is_bool($vatIncluded) || ($data['currency'] ?? null) !== 'TRY') {
            throw new ReadFailure('invalid_response');
        }
        $effective = self::date($data, 'effective_at');
        $expiry = self::date($data, 'valid_until');
        if ($expiry <= $effective) {
            throw new ReadFailure('invalid_response');
        }
        if ($now < $effective->getTimestamp()) {
            throw new ReadFailure('not_effective');
        }
        if ($now >= $expiry->getTimestamp()) {
            throw new ReadFailure('stale');
        }

        return new self([
            ...$scope, 'sku' => $sku, 'quantity' => $quantity, 'min_quantity' => $minimum,
            'unit' => self::text($data, 'unit'), 'price_list' => self::text($data, 'price_list'),
            'unit_price_minor' => $price, 'currency' => 'TRY',
            'vat_basis_points' => $vat, 'vat_included' => $vatIncluded,
            'effective_at' => $effective->format(self::UTC_FORMAT), 'valid_until' => $expiry->format(self::UTC_FORMAT),
        ]);
    }

    private static function text(array $data, string $key): string
    {
        $value = $data[$key] ?? null;
        if (!is_string($value) || trim($value) === '' || strlen($value) > 200) {
            throw new ReadFailure('invalid_response');
        }

        return $value;
    }

    private static function date(array $data, string $key): DateTimeImmutable
    {
        $value = self::text($data, $key);
        if (!preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z\z/', $value)) {
            throw new ReadFailure('invalid_response');
        }
        $date = DateTimeImmutable::createFromFormat('!'.self::UTC_FORMAT, $value, new DateTimeZone('UTC'));
        if ($date === false || $date->format(self::UTC_FORMAT) !== $value) {
            throw new ReadFailure('invalid_response');
        }

        return $date;
    }

    public function jsonSerialize(): array
    {
        return $this->view;
    }
}
