<?php
declare(strict_types=1);

function checkPanel(bool $ok, string $name): void
{
    if (!$ok) {
        throw new RuntimeException($name);
    }
    echo "PASS $name\n";
}

function panel(string $name, array $args = [], string $subject = 'MEMBER-A'): array
{
    $results = [];
    foreach ([
        [PHP_BINARY, dirname(__DIR__, 3).'/sdk/php/examples/standalone/bin/netopenx', $name],
        [PHP_BINARY, dirname(__DIR__, 3).'/sdk/laravel/test-app/artisan', 'netsis:'.$name],
    ] as $command) {
        $pipes = [];
        $process = proc_open([...$command, ...$args], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes,
            dirname(__DIR__, 3), [...getenv(), 'NETOPENX_DEMO_SUBJECT' => $subject]);
        if (!is_resource($process)) {
            throw new RuntimeException('Cannot start PHP');
        }
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);
        $json = json_decode($out, true);
        if (!is_array($json)) {
            throw new RuntimeException("$name returned non-JSON: $out $err");
        }
        $results[] = [$exit, $json];
    }
    if ($results[0] !== $results[1]) {
        throw new RuntimeException("$name has different standalone/Laravel output");
    }
    return $results[0];
}
