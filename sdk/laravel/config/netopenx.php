<?php
declare(strict_types=1);

return [
    'mock_url' => env('NETOPENX_MOCK_URL', 'http://127.0.0.1:8746'),
    // For the CLI fixture only; map a real session server-side in an application.
    'demo_subject' => env('NETOPENX_DEMO_SUBJECT', ''),
    'order_ledger' => env('NETOPENX_ORDER_LEDGER', ''),
    'mock_token' => env('NETOPENX_MOCK_TOKEN', 'local-read-demo'),
    'gateway_url' => env('NETOPENX_GATEWAY_URL', ''),
    'gateway_token' => env('NETOPENX_GATEWAY_TOKEN', ''),
    'order_lab_url' => env('NETOPENX_ORDER_LAB_URL', ''),
    'order_lab_token' => env('NETOPENX_ORDER_LAB_TOKEN', ''),
];
