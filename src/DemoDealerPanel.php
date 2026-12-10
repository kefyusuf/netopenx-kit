<?php
declare(strict_types=1);

namespace Kefyusuf\NetOpenX;

/** Read-only examples; subject comes from the host application's trusted session. */
final readonly class DemoDealerPanel
{
    private DemoDealerContext $dealer;

    public function __construct(string $trustedSubject)
    {
        $this->dealer = DemoDealerContext::fromTrustedSubject($trustedSubject);
    }

    public function orders(string $from, string $to, string $approval = 'all'): array
    {
        [$from, $to] = self::period($from, $to);
        if (!in_array($approval, ['all', 'pending', 'approved', 'rejected'], true)) {
            throw new ReadFailure('invalid_input');
        }
        $orders = [];
        foreach (DemoPanelData::orders($this->dealer->accountCode) as $row) {
            if ($row['date'] < $from || $row['date'] > $to
                || ($approval !== 'all' && $row['portal_approval'] !== $approval)) {
                continue;
            }
            unset($row['lines'], $row['approval_history']);
            $orders[] = $row;
        }
        usort($orders, static fn (array $a, array $b): int => [$b['date'], $b['reference']] <=> [$a['date'], $a['reference']]);
        return $this->success(['orders' => $orders]);
    }

    public function order(string $reference): array
    {
        if (!preg_match('/\A[A-Z0-9][A-Z0-9_-]{0,63}\z/', $reference)) {
            throw new ReadFailure('invalid_input');
        }
        foreach (DemoPanelData::orders($this->dealer->accountCode) as $row) {
            if ($row['reference'] === $reference) {
                return $this->success(['order' => $row]);
            }
        }
        throw new ReadFailure('not_found');
    }

    private function success(array $payload): array
    {
        return ['status' => 'ok', 'source' => 'synthetic_fixture', 'scope' => [
            'company' => 'DEMO-FIRM', 'branch' => 'MAIN',
            'dealer_id' => $this->dealer->dealerId, 'account_code' => $this->dealer->accountCode,
        ], ...$payload];
    }

    private static function date(string $date): string
    {
        if (!preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $date, $parts)
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            throw new ReadFailure('invalid_input');
        }
        return $date;
    }

    private static function period(string $from, string $to): array
    {
        if (self::date($from) > self::date($to)) {
            throw new ReadFailure('invalid_input');
        }
        return [$from, $to];
    }
}
