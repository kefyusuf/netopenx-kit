<?php
declare(strict_types=1);

namespace Kefyusuf\NetOpenX;

/** Shares output and exit-code semantics, not bootstrapping, between consumers. */
final class ReadCommands
{
    public static function run(callable $client, string $command, array $args): array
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
            } else {
                throw new ReadFailure('invalid_input');
            }
        } catch (ReadFailure $failure) {
            $result = ['status' => $failure->kind];
        }

        return [
            match ($result['status']) {
                'ok' => 0,
                'invalid_input', 'invalid_config', 'unauthorized', 'forbidden', 'not_found' => 2,
                default => 3,
            },
            ['mode' => 'mock', ...$result],
        ];
    }
}
