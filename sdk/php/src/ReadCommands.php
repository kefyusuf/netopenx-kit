<?php
declare(strict_types=1);

namespace Kefyusuf\NetOpenX;

/** Shares output and exit-code semantics, not bootstrapping, between consumers. */
final class ReadCommands
{
    public static function run(callable $client, string $command, array $args, string $trustedDemoSubject = '', string $mockOrderLedger = ''): array
    {
        try {
            if ($command === 'doctor' && $args === []) {
                $result = $client()->check();
            } elseif ($command === 'panel:orders' && in_array(count($args), [2, 3], true)) {
                $result = (new DemoDealerPanel($trustedDemoSubject))->orders(...$args);
            } elseif ($command === 'panel:statement' && count($args) === 3) {
                $result = (new DemoDealerPanel($trustedDemoSubject))->statement(...$args);
            } elseif ($command === 'panel:open-documents' && count($args) === 2) {
                $result = (new DemoDealerPanel($trustedDemoSubject))->openDocuments(...$args);
            } elseif ($command === 'panel:top-products' && in_array(count($args), [2, 3], true)) {
                $result = (new DemoDealerPanel($trustedDemoSubject))->topProducts(...$args);
            } elseif ($command === 'panel:order' && count($args) === 1) {
                $result = (new DemoDealerPanel($trustedDemoSubject))->order($args[0]);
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
            } elseif (in_array($command, ['order:submit', 'order:reconcile'], true)) {
                if (($command === 'order:reconcile' && count($args) !== 1)
                    || ($command === 'order:submit' && !in_array(count($args), [4, 5], true))
                    || !preg_match('/\\A[A-Z0-9][A-Z0-9_-]{0,63}\\z/', $args[0])) {
                    throw new ReadFailure('invalid_input');
                }
                if ($mockOrderLedger === '') {
                    throw new ReadFailure('invalid_config');
                }
                $dealer = DemoDealerContext::fromTrustedSubject($trustedDemoSubject);
                if ($command === 'order:submit') {
                    [$reference, $sku, $rawQuantity, $warehouse] = $args;
                    $scenario = $args[4] ?? 'normal';
                    $quantity = self::quantity($rawQuantity);
                    if ($quantity > 1000 || !in_array($scenario, ['normal', 'lost-response', 'unavailable'], true)
                        || !preg_match('/\\A[A-Z0-9][A-Z0-9_-]{0,63}\\z/', $sku)
                        || !preg_match('/\\A[A-Z0-9][A-Z0-9_-]{0,63}\\z/', $warehouse)) {
                        throw new ReadFailure('invalid_input');
                    }
                }
                $mock = $client();
                $service = new MockOrderAdmission($mock, $dealer, $mockOrderLedger, $mock->mockAdmissionInstance($dealer));
                $result = $command === 'order:reconcile' ? $service->reconcile($args[0])
                    : $service->submit(compact('reference', 'sku', 'quantity', 'warehouse'), $scenario);
            } else {
                throw new ReadFailure('invalid_input');
            }
        } catch (ReadFailure $failure) {
            $result = ['status' => $failure->kind];
        }

        return [
            match ($result['status']) {
                'ok', 'eligible', 'accepted' => 0,
                'invalid_input', 'invalid_config', 'unauthorized', 'forbidden', 'not_found', 'denied', 'review_required', 'conflict', 'no_local_record' => 2,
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
