<?php
declare(strict_types=1);
require __DIR__.'/panel-support.php';

[$code, $body] = panel('panel:orders', ['2026-12-01', '2026-12-10']);
checkPanel($code === 0 && $body['scope']['account_code'] === 'CARI-A'
    && array_column($body['orders'], 'reference') === ['B2B-A-002', 'B2B-A-001'], 'scoped inclusive order window, newest first');
[$code, $body] = panel('panel:orders', ['2026-12-01', '2026-12-10', 'pending']);
checkPanel($code === 0 && array_column($body['orders'], 'reference') === ['B2B-A-002']
    && $body['orders'][0]['erp_approval'] === 'not_submitted', 'portal pending distinct from ERP approval');
[$code, $body] = panel('panel:order', ['B2B-A-001']);
checkPanel($code === 0 && $body['order']['lines'][0]['delivered_milli'] === 2000
    && $body['order']['fulfillment'] === 'partial'
    && count($body['order']['approval_history']) === 2, 'order detail, partial shipment and approval history');
checkPanel(panel('panel:order', ['B2B-A-001'], 'MEMBER-B') === panel('panel:order', ['B2B-MISSING'], 'MEMBER-B'), 'foreign and missing details indistinguishable');
checkPanel(panel('panel:orders', ['2026-12-01', '2026-12-10'], '')[1]['status'] === 'forbidden', 'missing trusted subject fails');
checkPanel(panel('panel:orders', ['2026-02-30', '2026-12-10'])[1]['status'] === 'invalid_input'
    && panel('panel:orders', ['2026-12-01', '2026-12-10', 'stock-waiting'])[1]['status'] === 'invalid_input', 'invalid calendar date and non-approval filter rejected');
