<?php
declare(strict_types=1);

use Symfony\Component\Process\Process;
require dirname(__DIR__).'/vendor/autoload.php';

$root = dirname(__DIR__);
$tmp = sys_get_temp_dir().'/netsis-test-'.bin2hex(random_bytes(8));
mkdir($tmp, 0700);
$listener = stream_socket_server('tcp://127.0.0.1:0');
if (!$listener) { throw new RuntimeException('Cannot allocate loopback port'); }
$host = stream_socket_get_name($listener, false);
fclose($listener);
$server = new Process([PHP_BINARY, '-S', $host, 'mock/router.php'], $root, ['NETSIS_MOCK_DB' => $tmp.'/remote.sqlite'], null, null);
$server->start();
function check(bool $value, string $label): void {
    if (!$value) { throw new RuntimeException('FAIL: '.$label); }
}
function commandProcess(string $command, array $args = []): Process {
    global $root, $tmp, $host;
    return new Process([PHP_BINARY, 'artisan', $command, ...$args], $root, [
        'NETSIS_MOCK_URL' => 'http://'.$host, 'NETSIS_DEMO_DB' => $tmp.'/local.sqlite',
    ]);
}
function callCommand(string $command, array $args = []): array {
    $process = commandProcess($command, $args);
    $process->run();

    return result($process);
}
function result(Process $process): array {
    $exit = $process->getExitCode();
    $body = json_decode(trim($process->getOutput()), true);
    if (!is_array($body)) {
        throw new RuntimeException('Expected command JSON: '.$process->getOutput().$process->getErrorOutput());
    }
    return [$exit, $body];
}
function submit(string $order = 'fixtures/order.json', array $options = []): array {
    return callCommand('netsis:demo', [$order, ...$options]);
}
function assertState(array $result, int $exit, string $state): array {
    [$actualExit, $record] = $result;
    check($actualExit === $exit && ($record['status'] ?? null) === $state, $state.' '.json_encode($result));
    return $record;
}
function fixture(string $id, ?Closure $mutate = null): string {
    global $root, $tmp;
    $order = json_decode(file_get_contents($root.'/fixtures/order.json'), true, flags: JSON_THROW_ON_ERROR);
    $order['order_id'] = $id;
    if ($mutate) { $order = $mutate($order); }
    $file = $tmp.'/'.$id.'-'.bin2hex(random_bytes(3)).'.json';
    file_put_contents($file, json_encode($order, JSON_THROW_ON_ERROR));
    return $file;
}

try {
    for ($i=0; $i<100; $i++) {
        $probe = @stream_socket_client('tcp://'.$host, $errno, $error, 0.02);
        if ($probe) { fclose($probe); break; }
        usleep(30000);
    }
    $a = assertState(submit(), 0, 'sent');
    $b = assertState(submit(), 0, 'replayed');
    check($a['document'] === $b['document'], 'same document returned');
    echo "PASS regular submission and replay\n";

    $changed = fixture('SHOP-1001', function (array $o): array { $o['lines'][0]['quantity']=9; return $o; });
    assertState(submit($changed), 2, 'conflict');
    echo "PASS changed payload conflict\n";

    $bad = fixture('SHOP-BAD', function (array $o): array { $o['lines'][0]['sku']='MISSING'; return $o; });
    $rejected = assertState(submit($bad), 2, 'rejected');
    check(($rejected['field'] ?? null)==='lines.0.sku', 'field reported');
    echo "PASS ERP rejection with field\n";

    $lost = fixture('SHOP-LOST');
    assertState(submit($lost, ['--scenario=lost-response']), 3, 'unknown');
    assertState(submit($lost), 3, 'unknown');
    $done = assertState(callCommand('netsis:reconcile', ['SHOP-LOST']), 0, 'reconciled');
    $after = assertState(submit($lost), 0, 'replayed');
    check($done['document'] === $after['document'], 'same document after reconciliation');
    $db = new PDO('sqlite:'.$tmp.'/remote.sqlite');
    check((int) $db->query('SELECT COUNT(*) FROM orders')->fetchColumn()===2, 'only two accepted orders exist');
    check((int) $db->query('SELECT COUNT(*) FROM writes')->fetchColumn()===3, 'remote POST counts: success, rejection, lost response only');
    echo "PASS lost response, no retry, reconciliation, document count\n";

    $absent = fixture('SHOP-ABSENT');
    assertState(submit($absent, ['--scenario=unavailable']), 3, 'unknown');
    assertState(callCommand('netsis:reconcile', ['SHOP-ABSENT']), 3, 'unknown');
    assertState(submit($absent), 3, 'unknown');
    check((int) $db->query('SELECT COUNT(*) FROM writes')->fetchColumn()===4, 'no resend after absent document');
    echo "PASS unknown without a match stays blocked\n";
    $badCustomer = fixture('SHOP-NO-CUSTOMER', function (array $o): array { $o['customer_code']='MISSING'; return $o; });
    $record = assertState(submit($badCustomer), 2, 'rejected');
    check(($record['field'] ?? null)==='customer_code', 'customer field reported');
    $badQuantity = fixture('SHOP-NO-QUANTITY', function (array $o): array { $o['lines'][0]['quantity']=0; return $o; });
    assertState(submit($badQuantity), 2, 'invalid');
    check((int) $db->query('SELECT COUNT(*) FROM writes')->fetchColumn()===5, 'invalid quantity never sent');
    echo "PASS customer error and local quantity validation\n";

    $race = fixture('SHOP-RACE');
    $first = commandProcess('netsis:demo', [$race]);
    $second = commandProcess('netsis:demo', [$race]);
    $first->start();
    try {
        $second->start();
        $first->wait();
        $second->wait();
        $states = [result($first)[1]['status'], result($second)[1]['status']];
        check(count(array_filter($states, fn ($s) => $s==='sent'))===1, 'one concurrent process sends');
        check(count(array_filter($states, fn ($s) => in_array($s, ['replayed', 'unknown'], true)))===1,
            'other process does not send');
        check((int) $db->query('SELECT COUNT(*) FROM writes')->fetchColumn()===6, 'one remote POST during race');
        check((int) $db->query("SELECT COUNT(*) FROM orders WHERE order_id = 'SHOP-RACE'")->fetchColumn()===1,
            'one remote document during race');
        assertState(submit($race), 0, 'replayed');
    } finally {
        $first->stop(0.5);
        $second->stop(0.5);
    }
    echo "PASS concurrent calls claim one write\n";
    echo "7 scenarios passed\n";
} finally {
    $server->stop(0.5);
    unset($db);
    foreach (glob($tmp.'/*') as $path) { unlink($path); }
    rmdir($tmp);
}
