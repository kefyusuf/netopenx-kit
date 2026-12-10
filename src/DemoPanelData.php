<?php
declare(strict_types=1);

namespace Kefyusuf\NetOpenX;

/** Historical fixtures; not a projection of the simulated write ledger. */
final class DemoPanelData
{
    public static function orders(string $account): array
    {
        return match ($account) {
            'CARI-A' => [
                self::order('B2B-A-001', '2026-12-01', 'approved', 'approved', 'partial', 5000, 2000),
                self::order('B2B-A-002', '2026-12-10', 'pending', 'not_submitted', 'not_started', 3000, 0),
            ],
            'CARI-B' => [self::order('B2B-B-001', '2026-12-05', 'approved', 'approved', 'delivered', 9000, 9000)],
            default => throw new ReadFailure('forbidden'),
        };
    }

    /** Chronological journal. Settlements name the invoice they close. */
    public static function journal(string $account): array
    {
        return match ($account) {
            'CARI-A' => [
                self::movement('2026-12-01', 'INV-A-FUTURE', 'TRY', 1000000, '2026-12-20'),
                self::movement('2026-12-02', 'INV-A-USD', 'USD', 12345, '2026-12-20'),
                self::movement('2026-12-04', 'PAY-A-1', 'TRY', -400000, appliesTo: 'INV-A-FUTURE'),
                self::movement('2026-12-05', 'INV-A-TODAY', 'TRY', 200000, '2026-12-10'),
                self::movement('2026-12-06', 'INV-A-CLOSED', 'TRY', 150000, '2026-12-30'),
                self::movement('2026-12-07', 'PAY-A-2', 'TRY', -150000, appliesTo: 'INV-A-CLOSED'),
                self::movement('2026-12-10', 'INV-A-OVERDUE', 'TRY', 150000, '2026-12-09'),
            ],
            'CARI-B' => [self::movement('2026-12-01', 'INV-B-PAST', 'TRY', 250000, '2026-12-09')],
            default => throw new ReadFailure('forbidden'),
        };
    }

    private static function movement(string $date, string $document, string $currency, int $delta, ?string $due = null, ?string $appliesTo = null): array
    {
        return [
            'date' => $date, 'document' => $document, 'currency' => $currency, 'due_date' => $due,
            'debit_minor' => max(0, $delta), 'credit_minor' => max(0, -$delta), 'applies_to' => $appliesTo,
        ];
    }

    /** Synthetic invoice lines; day is posting date, not order date. */
    public static function sales(string $account): array
    {
        return match ($account) {
            'CARI-A' => [
                self::sale('2026-12-01', 'DEMO-SKU', 'invoice', 2000, 6),
                self::sale('2026-12-04', 'DEMO-SKU', 'return', 2500),
                self::sale('2026-12-05', 'DEMO-BOLT', 'invoice', 5000),
                self::sale('2026-12-05', 'DEMO-NUT', 'invoice', 5000),
                self::sale('2026-12-06', 'DEMO-SKU', 'cancelled', 90000),
                self::sale('2026-12-07', 'DEMO-NOT-INVOICED', 'pending', 90000),
                self::sale('2026-12-08', 'DEMO-NET-ZERO', 'invoice', 1000),
                self::sale('2026-12-09', 'DEMO-NET-ZERO', 'return', 1000),
            ],
            'CARI-B' => [self::sale('2026-12-01', 'DEMO-B-ONLY', 'invoice', 99000)],
            default => throw new ReadFailure('forbidden'),
        };
    }

    private static function sale(string $date, string $sku, string $kind, int $milli, int $unitsPerSaleUnit = 1): array
    {
        return [
            'date' => $date, 'sku' => $sku, 'kind' => $kind, 'quantity_milli' => $milli,
            'base_unit' => 'ADET', 'base_units_per_sale_unit' => $unitsPerSaleUnit,
        ];
    }

    private static function order(string $ref, string $date, string $portal, string $erp, string $fulfillment, int $ordered, int $delivered): array
    {
        $history = [['date' => $date, 'status' => 'pending']];
        if ($portal === 'approved') {
            $history[] = ['date' => $date, 'status' => 'approved'];
        }
        return [
            'reference' => $ref, 'date' => $date, 'portal_approval' => $portal,
            'erp_approval' => $erp, 'fulfillment' => $fulfillment, 'approval_history' => $history,
            'lines' => [[
                'sku' => 'DEMO-SKU', 'unit' => 'ADET', 'ordered_milli' => $ordered, 'delivered_milli' => $delivered,
            ]],
        ];
    }
}
