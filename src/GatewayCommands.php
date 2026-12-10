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
                default => throw new ReadFailure('invalid_input'),
            };
            return [0, $body];
        } catch (ReadFailure $failure) {
            return [2, ['code' => $failure->kind]];
        }
    }
}
