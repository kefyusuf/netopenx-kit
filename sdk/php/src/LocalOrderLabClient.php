<?php
declare(strict_types=1);

namespace Kefyusuf\NetOpenX;

/** Explicit loopback-only client for the synthetic order lab, not an ERP integration. */
final readonly class LocalOrderLabClient
{
    private LocalJsonTransport $transport;

    public function __construct(string $baseUrl, string $token)
    {
        $this->transport = new LocalJsonTransport($baseUrl, $token, simulation: true);
    }

    public function submit(string $reference, string $sku, int $quantity, string $warehouse): array
    {
        self::validateCode($reference);
        self::validateCode($sku);
        self::validateCode($warehouse);
        if ($quantity < 1 || $quantity > 1000) {
            throw new ReadFailure('invalid_input');
        }
        try {
            return self::outcome($this->transport->request(
                '/v1/simulation/orders', submission: compact('reference', 'sku', 'quantity', 'warehouse'),
            ), false);
        } catch (ReadFailure $failure) {
            if (!in_array($failure->kind, ['unreachable', 'invalid_response'], true)) {
                throw $failure;
            }
            // A write may already have happened. Keep the original reference and reconcile; never retry here.
            return ['status' => 'unknown', 'reason' => 'reconcile_required'];
        }
    }

    public function reconcile(string $reference): array
    {
        self::validateCode($reference);
        return self::outcome($this->transport->request('/v1/simulation/orders/'.$reference), true);
    }

    private static function validateCode(string $code): void
    {
        if (!preg_match('/\A[A-Z0-9][A-Z0-9_-]{0,63}\z/', $code)) {
            throw new ReadFailure('invalid_input');
        }
    }

    private static function outcome(array $body, bool $reconciliation): array
    {
        $reason = $body['reason'] ?? null;
        $valid = match ($body['status'] ?? null) {
            'accepted' => count($body) === 2 && is_string($body['document'] ?? null)
                && preg_match('/\ASIM-[a-f0-9]{16}\z/', $body['document']),
            'no_local_record' => $reconciliation && count($body) === 1,
            'unknown' => count($body) === 2 && $reason === 'reconcile_required',
            'conflict', 'denied', 'review_required' => count($body) === 2 && is_string($reason)
                && preg_match('/\A[a-z][a-z_0-9]{0,63}\z/', $reason),
            default => false,
        };
        if (!$valid) {
            throw new ReadFailure('invalid_response');
        }
        return $body;
    }
}
