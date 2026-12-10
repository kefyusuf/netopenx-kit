<?php
declare(strict_types=1);

namespace Kefyusuf\NetOpenX;

/** Loopback-only HTTP consumer of the demo gateway. */
final readonly class LocalGatewayClient
{
    private const NONNEGATIVE = '/\A(?:0|[1-9][0-9]{0,17})\z/';
    private const SIGNED = '/\A(?:0|-?[1-9][0-9]{0,17})\z/';
    private const POSITIVE = '/\A[1-9][0-9]{0,17}\z/';
    private const APPROVALS = ['pending', 'approved', 'rejected'];

    private LocalJsonTransport $transport;

    public function __construct(string $baseUrl, string $token = '')
    {
        $this->transport = new LocalJsonTransport($baseUrl, $token);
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
            || !self::matches($amount, self::NONNEGATIVE)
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

    public function orders(string $from, string $to, string $approval = 'all'): array
    {
        self::validatePeriod($from, $to);
        if ($approval !== 'all' && !in_array($approval, self::APPROVALS, true)) {
            throw new ReadFailure('invalid_input');
        }
        $body = $this->get("/v1/dealer/orders/$from/$to/$approval", true);
        if (count($body) !== 1 || !is_array($body['orders'] ?? null)) {
            throw new ReadFailure('invalid_response');
        }
        $seen = [];
        $previous = null;
        foreach ($body['orders'] as $order) {
            if (!$order instanceof \stdClass || count((array) $order) !== 5
                || !self::code($order->reference ?? null) || !self::date($order->date ?? null)
                || $order->date < $from || $order->date > $to
                || !in_array($order->portal_approval ?? null, self::APPROVALS, true)
                || !in_array($order->erp_approval ?? null, ['not_submitted', ...self::APPROVALS], true)
                || !in_array($order->fulfillment ?? null, ['not_started', 'partial', 'delivered'], true)
                || ($approval !== 'all' && $order->portal_approval !== $approval)) {
                throw new ReadFailure('invalid_response');
            }
            $key = $order->date.'/'.$order->reference;
            if (isset($seen[$order->reference]) || ($previous !== null && strcmp($key, $previous) >= 0)) {
                throw new ReadFailure('invalid_response');
            }
            $seen[$order->reference] = true;
            $previous = $key;
        }
        return $body;
    }

    public function insights(string $from, string $to, string $currency): array
    {
        self::validatePeriod($from, $to);
        if (!in_array($currency, ['TRY', 'USD'], true)) {
            throw new ReadFailure('invalid_input');
        }
        $body = $this->get("/v1/dealer/insights/$from/$to/$currency", true);
        if (count($body) !== 9 || ($body['currency'] ?? null) !== $currency
            || ($body['from'] ?? null) !== $from || ($body['to'] ?? null) !== $to
            || !self::matches($body['opening_minor'] ?? null, self::SIGNED)
            || !self::matches($body['closing_minor'] ?? null, self::SIGNED)
            || !self::matches($body['total_open_minor'] ?? null, self::NONNEGATIVE)
            || !is_array($body['movements'] ?? null) || !is_array($body['open_documents'] ?? null)
            || !is_array($body['top_products'] ?? null) || count($body['top_products']) > 5) {
            throw new ReadFailure('invalid_response');
        }
        foreach ($body['movements'] as $row) {
            if (!$row instanceof \stdClass || count((array) $row) !== 5 || !self::code($row->document ?? null)
                || !self::date($row->date ?? null) || $row->date < $from || $row->date > $to
                || !self::matches($row->debit_minor ?? null, self::NONNEGATIVE)
                || !self::matches($row->credit_minor ?? null, self::NONNEGATIVE)
                || !self::matches($row->balance_minor ?? null, self::SIGNED)) {
                throw new ReadFailure('invalid_response');
            }
        }
        foreach ($body['open_documents'] as $row) {
            if (!$row instanceof \stdClass || count((array) $row) !== 3 || !self::code($row->document ?? null)
                || !self::date($row->due_date ?? null) || $row->due_date <= $to
                || !self::matches($row->open_minor ?? null, self::POSITIVE)) {
                throw new ReadFailure('invalid_response');
            }
        }
        foreach ($body['top_products'] as $row) {
            if (!$row instanceof \stdClass || count((array) $row) !== 3
                || !self::code($row->sku ?? null) || !self::code($row->base_unit ?? null)
                || !self::matches($row->net_base_milli ?? null, self::POSITIVE)) {
                throw new ReadFailure('invalid_response');
            }
        }
        return $body;
    }

    public function dealerProfile(): array
    {
        $body = $this->get('/v1/dealer/profile', true);
        if (count($body) !== 5 || !self::code($body['dealer_id'] ?? null) || !self::code($body['account_code'] ?? null)
            || !self::text($body['display_name'] ?? null) || !is_bool($body['active'] ?? null)
            || !self::code($body['payment_terms_code'] ?? null)) {
            throw new ReadFailure('invalid_response');
        }
        return $body;
    }

    public function creditPreview(string $sku, int $quantity, string $warehouse): array
    {
        if (!self::code($sku) || $quantity < 1 || $quantity > 1000000 || !self::code($warehouse)) {
            throw new ReadFailure('invalid_input');
        }
        $body = $this->get("/v1/dealer/credit-preview/$sku/$quantity/$warehouse", true);
        $reason = $body['reason'] ?? null;
        $known = match ($body['status'] ?? null) {
            'eligible' => $reason === 'within_limit',
            'denied' => in_array($reason, ['credit_limit_exceeded', 'dealer_inactive', 'insufficient_stock'], true),
            'review_required' => $reason === 'credit_limit_exceeded',
            'indeterminate' => self::matches($reason, '/\A(dealer|stock|price|risk)_[a-z_]{1,60}\z/'),
            default => false,
        };
        $evidence = in_array($reason, ['within_limit', 'credit_limit_exceeded'], true);
        if (!$known || ($body['write_authorized'] ?? null) !== false || count($body) !== ($evidence ? 7 : 4)
            || !self::matches($body['policy_version'] ?? null, '/\Ademo-risk-v[1-9][0-9]*\z/')
            || ($evidence && (($body['currency'] ?? null) !== 'TRY'
                || !self::matches($body['gross_minor'] ?? null, self::NONNEGATIVE)
                || !self::matches($body['available_credit_minor'] ?? null, self::NONNEGATIVE)))) {
            throw new ReadFailure('invalid_response');
        }
        return $body;
    }

    private static function validatePeriod(string $from, string $to): void
    {
        if (!self::date($from) || !self::date($to) || $from > $to) {
            throw new ReadFailure('invalid_input');
        }
    }

    private static function date(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $value, $parts)
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    private static function matches(mixed $value, string $pattern): bool
    {
        return is_string($value) && preg_match($pattern, $value) === 1;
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
        return $this->transport->request($path, $protected);
    }
}
