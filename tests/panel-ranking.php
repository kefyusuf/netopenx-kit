<?php
declare(strict_types=1);
require __DIR__.'/panel-support.php';

[$code, $body] = panel('panel:top-products', ['2026-12-01', '2026-12-10']);
checkPanel($code === 0 && array_column($body['products'], 'sku') === ['DEMO-SKU', 'DEMO-BOLT', 'DEMO-NUT']
    && array_column($body['products'], 'net_base_milli') === [9500, 5000, 5000], 'posted invoices minus returns, converted units, stable ties');
checkPanel(panel('panel:top-products', ['2026-12-01', '2026-12-10', '1'])[1]['products'] === [$body['products'][0]], 'limit after aggregation');
checkPanel(panel('panel:top-products', ['2026-12-01', '2026-12-03'])[1]['products'][0]['net_base_milli'] === 12000, 'return belongs to its own posting date');
checkPanel(array_column(panel('panel:top-products', ['2026-12-01', '2026-12-10'], 'MEMBER-B')[1]['products'], 'sku') === ['DEMO-B-ONLY'], 'ranking scoped to dealer');
checkPanel(panel('panel:top-products', ['2026-12-11', '2026-12-12'])[1]['products'] === [], 'empty period successful without invented sales');
checkPanel(panel('panel:top-products', ['2026-12-01', '2026-12-10', '51'])[1]['status'] === 'invalid_input'
    && panel('panel:top-products', ['2026-12-10', '2026-12-01'])[1]['status'] === 'invalid_input', 'ranking rejects bad limits and reversed dates');
