<?php
declare(strict_types=1);

use Symfony\Component\Process\Process;

$root = dirname(__DIR__, 3);
require $root.'/sdk/laravel/test-app/vendor/autoload.php';
$dir = sys_get_temp_dir().'/nx-admission-'.bin2hex(random_bytes(8));
mkdir($dir, 0700);
$processes = [];
function ensure(bool $condition, string $message): void {
    if (!$condition) { throw new RuntimeException($message); }
}
function startMock(): string {
    global $root, $dir, $processes;
    $listener = stream_socket_server('tcp://127.0.0.1:0');
    $host = stream_socket_get_name($listener, false);
    fclose($listener);
    $server = new Process([PHP_BINARY, '-S', $host, 'sdk/php/tests/mock-router.php'], $root, [
        'NETOPENX_MOCK_ORDER_DB' => $dir.'/erp.sqlite',
    ], null, null);
    $processes[] = $server;
    $server->start();
    for ($i=0; $i<100; $i++) {
        $socket = @stream_socket_client('tcp://'.$host, $errno, $error, 0.05);
        if ($socket) { fclose($socket); return 'http://'.$host; }
        usleep(20000);
    }
    throw new RuntimeException('Mock failed to start');
}
function command(string $target, string $url, string $ledger, string $subject, string $op, string ...$args): Process {
    global $root, $dir;
    return new Process(
        $target === 'php' ? [PHP_BINARY, 'bin/netopenx', $op, ...$args] : [PHP_BINARY, 'artisan', 'netsis:'.$op, ...$args],
        $root.($target === 'php' ? '/sdk/php/examples/standalone' : '/sdk/laravel/test-app'),
        ['NETOPENX_MOCK_URL'=>$url, 'NETOPENX_ORDER_LEDGER'=>$dir.'/'.$ledger.'.sqlite', 'NETOPENX_DEMO_SUBJECT'=>$subject],
    );
}
function readRun(Process $process): array {
    $data = json_decode(trim($process->getOutput()), true);
    ensure(is_array($data), 'Invalid CLI output: '.$process->getOutput().$process->getErrorOutput());
    ensure(in_array($process->getExitCode(), [0, 2, 3], true), 'Unexpected exit');
    return $data;
}
function callOrder(string $target, string $url, string $ledger, string $subject, string $op, string ...$args): array {
    $job = command($target, $url, $ledger, $subject, $op, ...$args);
    $job->run();

    return readRun($job);
}
try {
    $first = startMock();
    $second = startMock();
    $a = command('php', $first, 'local-a', 'MEMBER-A', 'order:submit', 'RACE-1', 'DEMO-SKU', '3', 'W1');
    $b = command('laravel', $second, 'local-b', 'MEMBER-A', 'order:submit', 'RACE-2', 'DEMO-SKU', '3', 'W1');
    $processes[] = $a;
    $processes[] = $b;
    $a->start(); $b->start(); $a->wait(); $b->wait();
    $results = [readRun($a), readRun($b)];
    $states = array_column($results, 'status');
    sort($states);
    ensure($states === ['accepted','denied'], 'Race double spent: '.json_encode($results));
    $win = $results[0]['status']==='accepted' ? $results[0] : $results[1];
    $ref = $results[0]['status']==='accepted' ? 'RACE-1' : 'RACE-2';
    $ledger = $ref==='RACE-1' ? 'local-a' : 'local-b';
    $erp = new PDO('sqlite:'.$dir.'/erp.sqlite');
    ensure((int)$erp->query("SELECT COUNT(*) FROM orders WHERE outcome = 'accepted'")->fetchColumn() === 1, 'One committed order');
    $replay = callOrder('php',$first,$ledger,'MEMBER-A','order:submit',$ref,'DEMO-SKU','3','W1');
    ensure($replay['status']==='accepted' && $replay['document']===$win['document'], 'Replay did not return original');
    ensure(callOrder('php',$first,$ledger,'MEMBER-A','order:submit',$ref,'DEMO-SKU','4','W1')['status']==='conflict','Changed order accepted');
    $remoteReplay = callOrder('laravel',$second,'separate','MEMBER-A','order:submit',$ref,'DEMO-SKU','3','W1');
    ensure($remoteReplay['status']==='accepted' && $remoteReplay['document']===$win['document'], 'ERP retry did not reuse the original');
    ensure(callOrder('laravel',$second,'separate-conflict','MEMBER-A','order:submit',$ref,'DEMO-SKU','4','W1')['status']==='conflict',
        'ERP accepted a conflicting reference from another ledger');
    echo "PASS two processes/two ERP workers one acceptance; exact replay and conflict\n";

    $lost = callOrder('php',$first,'lost','MEMBER-A','order:submit','LOST','DEMO-SKU','1','W1','lost-response');
    ensure($lost['status']==='unknown', 'Lost response became definitive');
    ensure(callOrder('laravel',$second,'lost','MEMBER-A','order:submit','LOST','DEMO-SKU','1','W1')['status']==='unknown','Unknown was resent');
    $wrong = callOrder('php',$second,'lost','MEMBER-B','order:reconcile','LOST');
    ensure($wrong['status']==='no_local_record' && !isset($wrong['document']),'Cross-dealer record leaked');
    $resolved = callOrder('laravel',$second,'lost','MEMBER-A','order:reconcile','LOST');
    ensure($resolved['status']==='accepted' && isset($resolved['document']), 'No reconciliation result');
    ensure((int)$erp->query("SELECT COUNT(*) FROM writes WHERE reference = 'LOST'")->fetchColumn()===1,'Lost order replay issued a POST');
    echo "PASS lost response, no resubmit, scoped lookup\n";

    $unknown = callOrder('php',$first,'missing','MEMBER-A','order:submit','MISSING','DEMO-SKU','1','W1','unavailable');
    ensure($unknown['status']==='unknown','Unavailable not recognized');
    ensure(callOrder('php',$second,'missing','MEMBER-A','order:reconcile','MISSING')['status']==='unknown','Absence became known failure');
    ensure(callOrder('laravel',$second,'missing','MEMBER-A','order:submit','MISSING','DEMO-SKU','1','W1')['status']==='unknown','Missing order was resent');
    ensure((int)$erp->query("SELECT COUNT(*) FROM writes WHERE reference = 'MISSING'")->fetchColumn()===1, 'Absent order replay issued a POST');
    ensure(callOrder('php',$second,'review','MEMBER-B','order:submit','REVIEW','DEMO-SKU','3','W1')['status']==='review_required','Review was not preserved');
    ensure(callOrder('php',$second,'stock','MEMBER-A','order:submit','STOCK','DEMO-SKU','1','EMPTY')['reason']==='insufficient_stock','Stock did not gate order');
    ensure((int)$erp->query("SELECT COUNT(*) FROM orders WHERE outcome = 'accepted'")->fetchColumn()===2,'Incorrect committed order total');
    echo "PASS absent record, manual review, stock refusal, committed totals\n";
    echo "3 admission groups passed\n";
} finally {
    foreach (array_reverse($processes) as $process) { $process->stop(0.2); }
    unset($erp);
    foreach (glob($dir.'/*') as $path) { unlink($path); }
    rmdir($dir);
}
