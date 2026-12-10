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

    public function statement(string $currency, string $from, string $to): array
    {
        self::currency($currency);
        [$from, $to] = self::period($from, $to);
        $opening = $balance = 0;
        $rows = [];
        foreach (DemoPanelData::journal($this->dealer->accountCode) as $row) {
            if ($row['currency'] !== $currency || $row['date'] > $to) {
                continue;
            }
            $balance += $row['debit_minor'] - $row['credit_minor'];
            if ($row['date'] < $from) {
                $opening = $balance;
            } else {
                $rows[] = [...$row, 'balance_minor' => $balance];
            }
        }
        return $this->success([
            'currency' => $currency, 'from' => $from, 'to' => $to,
            'opening_minor' => $opening, 'closing_minor' => $balance, 'transactions' => $rows,
        ]);
    }

    public function openDocuments(string $currency, string $asOf): array
    {
        self::currency($currency);
        $asOf = self::date($asOf);
        $documents = $payments = [];
        foreach (DemoPanelData::journal($this->dealer->accountCode) as $row) {
            if ($row['currency'] !== $currency || $row['date'] > $asOf) {
                continue;
            }
            if ($row['due_date'] !== null && $row['due_date'] > $asOf) {
                $documents[$row['document']] = $row;
            }
            if ($row['applies_to'] !== null) {
                $ref = $row['applies_to'];
                $payments[$ref] = ($payments[$ref] ?? 0) + $row['credit_minor'];
            }
        }
        $rows = [];
        foreach ($documents as $ref => $document) {
            $open = $document['debit_minor'] - ($payments[$ref] ?? 0);
            if ($open > 0) {
                $rows[] = [
                    'document' => $ref, 'date' => $document['date'], 'due_date' => $document['due_date'],
                    'original_minor' => $document['debit_minor'], 'open_minor' => $open,
                ];
            }
        }
        usort($rows, static fn (array $a, array $b): int => [$a['due_date'], $a['document']] <=> [$b['due_date'], $b['document']]);
        return $this->success([
            'currency' => $currency, 'as_of' => $asOf,
            'documents' => $rows, 'total_open_minor' => array_sum(array_column($rows, 'open_minor')),
        ]);
    }

    private static function currency(string $currency): void
    {
        if (!in_array($currency, ['TRY', 'USD'], true)) {
            throw new ReadFailure('invalid_input');
        }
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
