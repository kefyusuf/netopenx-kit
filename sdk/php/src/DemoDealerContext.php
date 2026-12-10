<?php
declare(strict_types=1);

namespace Kefyusuf\NetOpenX;

/** Synthetic app subject binding; not an authentication system. */
final readonly class DemoDealerContext
{
    private function __construct(
        public string $dealerId,
        public string $accountCode,
        private string $fixtureToken,
    ) {}

    public static function fromTrustedSubject(string $subject): self
    {
        return match ($subject) {
            'MEMBER-A' => new self('BAYI-A', 'CARI-A', 'fixture-dealer-a'),
            'MEMBER-B' => new self('BAYI-B', 'CARI-B', 'fixture-dealer-b'),
            'RISK-STALE' => new self('BAYI-A', 'CARI-A', 'fixture-risk-stale'),
            'RISK-OFFLINE' => new self('BAYI-A', 'CARI-A', 'fixture-risk-offline'),
            'RISK-EXACT' => new self('BAYI-A', 'CARI-A', 'fixture-risk-exact'),
            'RISK-FOREIGN' => new self('BAYI-A', 'CARI-A', 'fixture-risk-foreign'),
            'RISK-INACTIVE' => new self('BAYI-A', 'CARI-A', 'fixture-risk-inactive'),
            default => throw new ReadFailure('forbidden'),
        };
    }

    public function fixtureToken(): string
    {
        return $this->fixtureToken;
    }

    public function checkScope(array $body): array
    {
        $expected = [
            'dealer_id' => $this->dealerId, 'account_code' => $this->accountCode,
            'company' => 'DEMO-FIRM', 'branch' => 'MAIN',
        ];
        foreach ($expected as $key => $value) {
            if (($body[$key] ?? null) !== $value) {
                throw new ReadFailure('invalid_response');
            }
        }

        return $expected;
    }
}
