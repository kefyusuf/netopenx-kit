<?php
declare(strict_types=1);

namespace Kefyusuf\NetOpenX;

/** Shares output and exit-code semantics, not bootstrapping, between consumers. */
final class ReadCommands
{
    public static function run(callable $client, string $command, array $args, string $trustedDemoSubject = ''): array
    {
        try {
            if ($command === 'doctor' && $args === []) {
                $result = $client()->check();
            } elseif (in_array($command, ['item:show', 'account:show'], true) && count($args) === 1) {
                $record = $command === 'item:show' ? $client()->item($args[0]) : $client()->account($args[0]);
                $result = ['status' => 'ok', 'record' => $record];
            } elseif ($command === 'catalog:show' && count($args) === 1) {
                $result = ['status' => 'ok', 'item' => $client()->catalogItem($args[0])];
            } elseif ($command === 'stock:show' && count($args) === 4) {
                $result = ['status' => 'ok', 'stock' => $client()->warehouseStock(...$args)];
            } elseif ($command === 'dealer:show' && $args === []) {
                $dealer = DemoDealerContext::fromTrustedSubject($trustedDemoSubject);
                $result = ['status' => 'ok', 'dealer' => $client()->dealerProfile($dealer)];
            } elseif ($command === 'price:show' && count($args) === 2) {
                $dealer = DemoDealerContext::fromTrustedSubject($trustedDemoSubject);
                $quantity = self::quantity($args[1]);
                $result = ['status' => 'ok', 'quote' => $client()->dealerPrice($dealer, $args[0], $quantity)];
            } elseif ($command === 'order:preview' && count($args) === 3) {
                $dealer = DemoDealerContext::fromTrustedSubject($trustedDemoSubject);
                $quantity = self::quantity($args[1]);
                $result = (new MockOrderPreview($client()))->assess($dealer, $args[0], $quantity, $args[2]);
            } else {
                throw new ReadFailure('invalid_input');
            }
        } catch (ReadFailure $failure) {
            $result = ['status' => $failure->kind];
        }

        return [
            match ($result['status']) {
                'ok', 'eligible' => 0,
                'invalid_input', 'invalid_config', 'unauthorized', 'forbidden', 'not_found', 'denied', 'review_required' => 2,
                default => 3,
            },
            ['mode' => 'mock', ...$result],
        ];
    }

    private static function quantity(mixed $value): int
    {
        if (!is_string($value) || !preg_match('/\\A[1-9][0-9]{0,6}\\z/', $value) || (int) $value > 1000000) {
            throw new ReadFailure('invalid_input');
        }

        return (int) $value;
    }
}
