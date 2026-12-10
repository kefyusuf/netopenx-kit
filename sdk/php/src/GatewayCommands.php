<?php
declare(strict_types=1);

namespace Kefyusuf\NetOpenX;

final class GatewayCommands
{
    public static function run(array $args, string $url, string $token, string $orderUrl = '', string $orderToken = ''): array
    {
        try {
            if (!array_is_list($args) || array_filter($args, 'is_string') !== $args) {
                throw new ReadFailure('invalid_input');
            }
            $operation = $args[0] ?? '';
            $count = count($args);
            if (in_array($operation, ['submit', 'reconcile'], true)) {
                $lab = new LocalOrderLabClient($orderUrl, $orderToken);
                return [0, match (true) {
                    $operation === 'submit' && $count === 5 => $lab->submit(
                        $args[1], $args[2], self::quantity($args[3]), $args[4],
                    ),
                    $operation === 'reconcile' && $count === 2 => $lab->reconcile($args[1]),
                    default => throw new ReadFailure('invalid_input'),
                }];
            }
            $client = new LocalGatewayClient($url, $token);
            $body = match (true) {
                $args === ['health'] => $client->health(),
                $count === 3 && $operation === 'stock' => $client->stock($args[1], $args[2]),
                $count === 2 && in_array($operation, ['catalog', 'product'], true) => $client->product($args[1]),
                $count === 3 && $operation === 'price' => $client->price($args[1], self::quantity($args[2])),
                $count === 4 && $operation === 'orders' => $client->orders($args[1], $args[2], $args[3]),
                $count === 4 && $operation === 'insights' => $client->insights($args[1], $args[2], $args[3]),
                $args === ['profile'] => $client->dealerProfile(),
                $count === 4 && $operation === 'credit-preview' => $client->creditPreview(
                    $args[1], self::quantity($args[2]), $args[3],
                ),
                default => throw new ReadFailure('invalid_input'),
            };
            return [0, $body];
        } catch (ReadFailure $failure) {
            return [2, ['code' => $failure->kind]];
        }
    }

    private static function quantity(string $raw): int
    {
        if (!preg_match('/\A[1-9][0-9]{0,6}\z/', $raw)) {
            throw new ReadFailure('invalid_input');
        }
        return (int) $raw;
    }
}
