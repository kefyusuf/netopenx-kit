<?php
declare(strict_types=1);

/** Fixture only. Both workers share this file-backed ERP, not the integration's attempt ledger. */
function mockAdmission(string $path): never
{
    $method = $_SERVER['REQUEST_METHOD'];
    $scope = match ($_SERVER['HTTP_AUTHORIZATION'] ?? '') {
        'Bearer fixture-dealer-a' => ['dealer_id'=>'BAYI-A', 'account_code'=>'CARI-A', 'company'=>'DEMO-FIRM', 'branch'=>'MAIN'],
        'Bearer fixture-dealer-b' => ['dealer_id'=>'BAYI-B', 'account_code'=>'CARI-B', 'company'=>'DEMO-FIRM', 'branch'=>'MAIN'],
        default => answer(403, ['status'=>'forbidden']),
    };
    $file = getenv('NETOPENX_MOCK_ORDER_DB');
    if ($file === false || $file === '') {
        answer(503, ['status'=>'mock_writes_disabled']);
    }
    $db = new PDO('sqlite:'.$file);
    $db->exec('PRAGMA busy_timeout=5000');
    $db->exec('CREATE TABLE IF NOT EXISTS identity (singleton INTEGER PRIMARY KEY, id TEXT NOT NULL)');
    $db->exec("INSERT OR IGNORE INTO identity VALUES (1, lower(hex(randomblob(16))))");
    $instance = $db->query('SELECT id FROM identity WHERE singleton=1')->fetchColumn();
    if ($method === 'GET' && $path === '/demo/admission/capability') {
        answer(200, ['mock'=>true, 'admission'=>'sqlite-v1', 'instance'=>$instance]);
    }
    $db->exec('CREATE TABLE IF NOT EXISTS orders (
        account TEXT NOT NULL, reference TEXT NOT NULL, digest TEXT NOT NULL, outcome TEXT NOT NULL,
        reason TEXT NOT NULL, document TEXT, qty INTEGER NOT NULL, gross INTEGER NOT NULL,
        PRIMARY KEY(account, reference)
    )');
    $db->exec('CREATE TABLE IF NOT EXISTS writes (reference TEXT NOT NULL)');
    $find = $db->prepare('SELECT reference, digest, outcome, reason, document FROM orders WHERE account=? AND reference=?');
    if ($method === 'GET' && preg_match('~\A/demo/admission/orders/([A-Z0-9][A-Z0-9_-]{0,63})\z~', $path, $match)) {
        $find->execute([$scope['account_code'], $match[1]]);
        $stored = $find->fetch(PDO::FETCH_ASSOC);
        if ($stored === false) { answer(404, ['status'=>'missing']); }
        answer(200, ['mock'=>true, 'order'=>[...$scope, 'instance'=>$instance, ...$stored]]);
    }
    if ($method !== 'POST' || $path !== '/demo/admission/orders') {
        answer(405, ['status'=>'blocked']);
    }
    $body = file_get_contents('php://input', false, null, 0, 2049);
    $args = is_string($body) && strlen($body) <= 2048 ? json_decode($body, true) : null;
    $order = $args['order'] ?? null;
    $scenario = $args['scenario'] ?? null;
    if (($_SERVER['HTTP_X_NETOPENX_SIMULATION'] ?? null) !== 'sqlite-v1'
        || ($args['instance'] ?? null) !== $instance
        || !is_array($order) || array_keys($order) !== ['reference','sku','quantity','warehouse']
        || !in_array($scenario, ['normal','lost-response','unavailable'], true)) {
        answer(400, ['status'=>'invalid_input']);
    }

    foreach (['reference','sku','warehouse'] as $name) {
        if (!is_string($order[$name]) || !preg_match('/\A[A-Z0-9][A-Z0-9_-]{0,63}\z/', $order[$name])) {
            answer(400, ['status'=>'invalid_input']);
        }
    }
    $reference = $order['reference'];
    $qty = $order['quantity'];
    if (!is_int($qty) || $qty < 1 || $qty > 1000) {
        answer(400, ['status'=>'invalid_input']);
    }
    $digest = hash('sha256', json_encode($order, JSON_THROW_ON_ERROR));
    $db->prepare('INSERT INTO writes VALUES (?)')->execute([$reference]);
    if ($scenario === 'unavailable') { answer(503, ['status'=>'unavailable']); }

    $db->exec('BEGIN IMMEDIATE');
    try {
        $find->execute([$scope['account_code'], $reference]);
        $stored = $find->fetch(PDO::FETCH_ASSOC);
        $find->closeCursor();
        if ($stored !== false) {
            if (!hash_equals($stored['digest'], $digest)) {
                $stored = ['reference'=>$reference,'digest'=>$digest,'outcome'=>'conflict','reason'=>'reference_reused'];
            }
        } else {
            $sum = $db->prepare("SELECT COALESCE(SUM(gross),0) FROM orders WHERE account=? AND outcome='accepted'");
            $sum->execute([$scope['account_code']]);
            $committed = (int) $sum->fetchColumn();
            $sum->closeCursor();
            // Exactly one fixture SKU and sellable warehouse; all dealers share inventory here.
            $stockUsed = (int) $db->query("SELECT COALESCE(SUM(qty),0) FROM orders WHERE outcome='accepted'")->fetchColumn();
            $isA = $scope['dealer_id']==='BAYI-A';
            $gross = intdiv(($isA ? ($qty >= 10 ? 110000 : 120000) : 135000) * $qty * 120, 100);
            [$outcome,$reason] = match (true) {
                $order['sku'] !== 'DEMO-SKU' => ['denied','sku_not_supported'],
                $order['warehouse'] !== 'W1' || $qty > 10 - $stockUsed => ['denied','insufficient_stock'],
                $gross > ($isA ? 600000 : 200000) - $committed => [$isA ? 'denied' : 'review_required','credit_limit_exceeded'],
                default => ['accepted','within_limit'],
            };
            $doc = $outcome==='accepted' ? 'SIM-'.bin2hex(random_bytes(8)) : null;
            $db->prepare('INSERT INTO orders VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$scope['account_code'],$reference,$digest,$outcome,$reason,$doc,$qty,$gross]);
            $stored = ['reference'=>$reference,'digest'=>$digest,'outcome'=>$outcome,'reason'=>$reason,'document'=>$doc];
        }
        $db->exec('COMMIT');
    } catch (Throwable $e) {
        $db->exec('ROLLBACK');
        throw $e;
    }
    if (($scenario === 'lost-response' || getenv('NETOPENX_MOCK_TEST_LOST_REFERENCE') === $reference)
        && $stored['outcome'] === 'accepted') {
        usleep(1400000);
    }
    answer(200, ['mock'=>true,'order'=>[...$scope,'instance'=>$instance,...$stored]]);
}
