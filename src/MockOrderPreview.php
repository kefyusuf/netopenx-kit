<?php
declare(strict_types=1);

namespace Kefyusuf\NetOpenX;

/** Read-only advisory preview; never reserves stock/credit and never writes. */
final readonly class MockOrderPreview
{
    public function __construct(private MockReadClient $client) {}

    public function assess(DemoDealerContext $dealer, string $sku, int $quantity, string $warehouse): array
    {
        if ($quantity < 1 || $quantity > 1000000
            || !preg_match('/\A[A-Z0-9][A-Z0-9_-]{0,63}\z/', $sku)
            || !preg_match('/\A[A-Z0-9][A-Z0-9_-]{0,63}\z/', $warehouse)) {
            throw new ReadFailure('invalid_input');
        }

        $stage = 'dealer';
        try {
            $profile = $this->client->dealerProfile($dealer)->jsonSerialize();
            if (!$profile['active']) {
                return self::decision('denied', 'dealer_inactive');
            }
            $stage = 'stock';
            $stock = $this->client->warehouseStock($sku, $profile['company'], $profile['branch'], $warehouse);
            // The fixture quote uses whole pieces. Do not round fractional availability up.
            if ($quantity > (int) explode('.', $stock->sellable, 2)[0]) {
                return self::decision('denied', 'insufficient_stock');
            }
            $stage = 'price';
            $quote = $this->client->dealerPrice($dealer, $sku, $quantity)->jsonSerialize();
            if ($quote['unit'] !== 'PCS') {
                throw new ReadFailure('invalid_response');
            }
            $gross = self::gross($quantity, $quote['unit_price_minor'], $quote['vat_basis_points'], $quote['vat_included']);
            $stage = 'risk';
            $risk = $this->client->dealerRisk($dealer);
            $remaining = $risk->remainingMinor();
            $evidence = [
                'currency' => 'TRY', 'gross_minor' => $gross, 'available_credit_minor' => max(0, $remaining),
            ];
            if ($gross <= $remaining) {
                return self::decision('eligible', 'within_limit', $evidence);
            }

            return self::decision($risk->policy === 'review' ? 'review_required' : 'denied', 'credit_limit_exceeded', $evidence);
        } catch (ReadFailure $failure) {
            return self::decision('indeterminate', $stage.'_'.$failure->kind);
        }
    }

    private static function gross(int $quantity, int $price, int $vat, bool $included): int
    {
        if ($price > intdiv(PHP_INT_MAX, $quantity)) {
            throw new ReadFailure('invalid_response');
        }
        $subtotal = $quantity * $price;
        if ($included) {
            return $subtotal;
        }
        // Round half-up once for this one-line mock. Dividing before multiplying avoids overflow.
        $tax = intdiv($subtotal, 10000) * $vat + intdiv(($subtotal % 10000) * $vat + 5000, 10000);
        if ($subtotal > PHP_INT_MAX - $tax) {
            throw new ReadFailure('invalid_response');
        }

        return $subtotal + $tax;
    }

    private static function decision(string $status, string $reason, array $evidence = []): array
    {
        return [
            'status' => $status, 'reason' => $reason, 'write_authorized' => false,
            'policy_version' => DemoRiskSnapshot::POLICY_VERSION, ...$evidence,
        ];
    }
}
