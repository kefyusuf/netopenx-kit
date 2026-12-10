<?php
declare(strict_types=1);

namespace Kefyusuf\NetOpenX;

final class GatewayCommands
{
    public static function run(array $args, string $url, string $token): array
    {
        try {
            $client = new LocalGatewayClient($url, $token);
            $body = match (true) {
                $args === ['health'] => $client->health(),
                count($args) === 3 && $args[0] === 'stock' => $client->stock($args[1], $args[2]),
                count($args) === 2 && $args[0] === 'product' => $client->product($args[1]),
                count($args) === 3 && $args[0] === 'price'
                    && preg_match('/\A[1-9][0-9]{0,6}\z/', $args[2]) => $client->price($args[1], (int) $args[2]),
                default => throw new ReadFailure('invalid_input'),
            };
            return [0, $body];
        } catch (ReadFailure $failure) {
            return [2, ['code' => $failure->kind]];
        }
    }
}
