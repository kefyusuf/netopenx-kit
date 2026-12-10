<?php
declare(strict_types=1);
require __DIR__.'/panel-support.php';

[$code, $body] = panel('panel:statement', ['TRY', '2026-12-04', '2026-12-10']);
checkPanel($code === 0 && $body['opening_minor'] === 1000000 && $body['closing_minor'] === 950000
    && array_column($body['transactions'], 'balance_minor') === [600000, 800000, 950000, 800000, 950000], 'statement opening, split settlement and running balance');
checkPanel(panel('panel:statement', ['USD', '2026-12-01', '2026-12-10'])[1]['closing_minor'] === 12345, 'USD separate from TRY');
[$code, $body] = panel('panel:open-documents', ['TRY', '2026-12-10']);
checkPanel($code === 0 && array_column($body['documents'], 'document') === ['INV-A-FUTURE']
    && $body['documents'][0]['open_minor'] === 600000 && $body['total_open_minor'] === 600000, 'partial payment, future due only, closed and due-today excluded');
checkPanel(panel('panel:open-documents', ['TRY', '2026-12-03'])[1]['documents'][0]['open_minor'] === 1000000, 'as-of excludes future settlements');
checkPanel(panel('panel:open-documents', ['TRY', '2026-12-10'], 'MEMBER-B')[1]['documents'] === [], 'open documents never cross dealers');
checkPanel(panel('panel:statement', ['GBP', '2026-12-01', '2026-12-10'])[1]['status'] === 'invalid_input'
    && panel('panel:open-documents', ['TRY', '2026-2-10'])[1]['status'] === 'invalid_input', 'unsupported currency and invalid date rejected');
