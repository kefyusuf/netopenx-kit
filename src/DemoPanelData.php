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
