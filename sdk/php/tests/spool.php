<?php
declare(strict_types=1);

use Symfony\Component\Process\Process;

$root = dirname(__DIR__, 3);
require $root.'/sdk/laravel/test-app/vendor/autoload.php';
$tmp = sys_get_temp_dir().'/nx-spool-'.bin2hex(random_bytes(8));
mkdir($tmp, 0700);
foreach (['inbox','processing','results','rejected'] as $folder) { mkdir($tmp.'/'.$folder, 0700); }
$socket = stream_socket_server('tcp://127.0.0.1:0');
$host = stream_socket_get_name($socket, false);
fclose($socket);
$mock = new Process([PHP_BINARY,'-S',$host,'sdk/php/tests/mock-router.php'],$root,[
    'NETOPENX_MOCK_ORDER_DB'=>$tmp.'/erp.sqlite',
    'NETOPENX_MOCK_TEST_LOST_REFERENCE'=>'LOST',
],null,null);
$mock->start();
function checkSpool(bool $condition, string $label): void {
    if (!$condition) { throw new RuntimeException($label); }
}
function runner(string ...$args): Process {
    global $root,$tmp,$host,$testSubject;
    return new Process([PHP_BINARY,'bin/legacy-spool',$tmp,...$args],$root.'/sdk/php/examples/standalone',[
        'NETOPENX_MOCK_URL'=>'http://'.$host,'NETOPENX_DEMO_SUBJECT'=>$testSubject ?? 'MEMBER-A','NETOPENX_ORDER_LEDGER'=>$tmp.'/ledger.sqlite',
    ]);
}
function runSpool(string ...$args): array {
    $job=runner(...$args);
    $job->run();
    $json=json_decode(trim($job->getOutput()),true);
    checkSpool(is_array($json),'No JSON: '.$job->getOutput().$job->getErrorOutput());

    return $json;
}
function jobFile(string $reference, string $folder='inbox', array $extra=[]): string {
    global $tmp;
    $path=$tmp.'/'.$folder.'/'.$reference.'.json';
    file_put_contents($path,json_encode(['schema_version'=>1,'reference'=>$reference,'sku'=>'DEMO-SKU','quantity'=>1,'warehouse'=>'W1',...$extra],JSON_THROW_ON_ERROR));

    return $path;
}
function resultFile(string $reference, string $suffix=''): array {
    global $tmp;
    $p=$tmp.'/results/'.$reference.$suffix.'.json';
    checkSpool(is_file($p),'Result is missing '.$p);

    return json_decode(file_get_contents($p),true,flags:JSON_THROW_ON_ERROR);
}
try {
    for ($i=0; $i<100; $i++) {
        $probe=@stream_socket_client('tcp://'.$host,$errno,$error,0.03);
        if ($probe) { fclose($probe); break; }
        usleep(20000);
    }
    file_put_contents($tmp.'/inbox/.partial.tmp','{"schema_version":');
    checkSpool(runSpool('drain')['processed']===0,'Partial file processed');
    require $root.'/sdk/php/examples/legacy-producer/publish.php';
    $job=['schema_version'=>1,'reference'=>'ORDER-1','sku'=>'DEMO-SKU','quantity'=>1,'warehouse'=>'W1'];
    checkSpool(netopenx_publish_job($tmp.'/inbox',$job),'Producer did not publish');
    checkSpool(!netopenx_publish_job($tmp.'/inbox',[...$job,'quantity'=>2]),'Producer overwrote a pending file');
    checkSpool(runSpool('drain')['processed']===1,'Ready file not processed');
    checkSpool(resultFile('ORDER-1')['result']['status']==='accepted','No accepted standalone result');
    echo "PASS staged publication, no overwrite, result file\n";

    $original=resultFile('ORDER-1');
    jobFile('ORDER-1',extra:['quantity'=>2]);
    checkSpool(runSpool('drain')['duplicates']===1,'Duplicate did not quarantine');
    checkSpool(resultFile('ORDER-1')===$original && count(glob($tmp.'/rejected/*'))===1,'Duplicate replaced baseline');
    jobFile('BAD',extra:['dealer'=>'BAYI-B']);
    jobFile('MALFORMED'); file_put_contents($tmp.'/inbox/MALFORMED.json','{');
    jobFile('BIG'); file_put_contents($tmp.'/inbox/BIG.json',str_repeat('x',5000));
    checkSpool(runSpool('drain')['processed']===3,'Invalid files not classified');
    foreach (['BAD','MALFORMED','BIG'] as $id) {
        checkSpool(resultFile($id)['result']['status']==='invalid_job','Invalid job was passed through');
    }
    echo "PASS duplicate quarantined; invalid files never dispatched\n";

    jobFile('LOST');
    runSpool('drain');
    checkSpool(resultFile('LOST')['result']['status']==='unknown','Lost response was not marked unknown');
    checkSpool(runSpool('drain')['processed']===0,'Unknown retried on cron');
    $resolved=runSpool('reconcile','LOST');
    checkSpool($resolved['result']['status']==='accepted' && resultFile('LOST','.reconciled')===$resolved,'Read-only recovery failed');
    checkSpool(resultFile('LOST')['result']['status']==='unknown','History was overwritten');
    jobFile('CRASH','processing');
    checkSpool(runSpool('drain')['processed']===0,'Claim recovered by resending');
    checkSpool(runSpool('reconcile','CRASH')['result']['status']==='unknown','Missing attempt treated definitive');
    echo "PASS lost response and crash-shaped claims never resent\n";

    jobFile('RACE');
    $a=runner('drain');$b=runner('drain');
    $a->start();$b->start();$a->wait();$b->wait();
    checkSpool($a->getExitCode()!==null && $b->getExitCode()!==null && is_file($tmp.'/results/RACE.json'),'No worker result');
    $db=new PDO('sqlite:'.$tmp.'/erp.sqlite');
    $writes=$db->query('SELECT reference, COUNT(*) FROM writes GROUP BY reference ORDER BY reference')->fetchAll(PDO::FETCH_KEY_PAIR);
    checkSpool($writes===['LOST'=>1,'ORDER-1'=>1,'RACE'=>1],'Unexpected ERP POST count: '.json_encode($writes));
    checkSpool(runSpool('reconcile','RACE')['result']['status']==='accepted','Accepted historical result changed during reconcile');
    $testSubject='MEMBER-B';
    checkSpool(runSpool('drain')['status']==='spool_binding_mismatch','Spool accepted changed dealer binding');
    $testSubject='MEMBER-A';
    echo "PASS concurrent worker claim, exact ERP write counts and dealer binding\n";
    echo "4 legacy spool groups passed\n";
} finally {
    $mock->stop(0.5);
    unset($db);
    foreach (['inbox','processing','results','rejected'] as $folder) {
        foreach (new FilesystemIterator($tmp.'/'.$folder) as $f) { unlink($f->getPathname()); }
        rmdir($tmp.'/'.$folder);
    }
    foreach (new FilesystemIterator($tmp) as $f) { unlink($f->getPathname()); }
    rmdir($tmp);
}
