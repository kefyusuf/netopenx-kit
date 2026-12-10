<?php

declare(strict_types=1);

use App\DemoTransfer;
use Illuminate\Support\Facades\Artisan;

$transfer = static fn () => new DemoTransfer(
    getenv('NETSIS_DEMO_DB') ?: storage_path('transfers.sqlite'),
    getenv('NETSIS_MOCK_URL') ?: 'http://127.0.0.1:8745',
);
$emit = static function ($command, array $result): int {
    $command->line(json_encode($result, JSON_THROW_ON_ERROR));

    return match ($result['status']) {
        'sent', 'replayed', 'reconciled' => 0,
        'unknown' => 3,
        'not_sent' => 4,
        default => 2,
    };
};

Artisan::command('netsis:demo {file=fixtures/order.json} {--scenario=normal}', function () use ($transfer, $emit): int {
    try {
        $scenario = $this->option('scenario');
        if (! in_array($scenario, ['normal', 'lost-response', 'unavailable'], true)) {
            throw new InvalidArgumentException('scenario');
        }
        $file = $this->argument('file');
        $raw = is_file($file) ? @file_get_contents($file, false, null, 0, 1048577) : false;
        if ($raw === false || strlen($raw) > 1048576) {
            throw new InvalidArgumentException('file');
        }
        $decoded = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
        if (! is_array($decoded)) {
            throw new InvalidArgumentException('file');
        }

        return $emit($this, $transfer()->submit(DemoTransfer::order($decoded), $scenario));
    } catch (JsonException|InvalidArgumentException $e) {
        return $emit($this, ['status' => 'invalid', 'field' => $e instanceof JsonException ? 'json' : $e->getMessage()]);
    }
})->purpose('Send a fictional customer order to the loopback mock');

Artisan::command('netsis:reconcile {order}', function () use ($transfer, $emit): int {
    try {
        return $emit($this, $transfer()->reconcile(DemoTransfer::code($this->argument('order'), 'order_id')));
    } catch (InvalidArgumentException $e) {
        return $emit($this, ['status' => 'invalid', 'field' => $e->getMessage()]);
    }
})->purpose('Look up a fictional order; never sends a new order');
