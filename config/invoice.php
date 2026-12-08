<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Invoice templates
    |--------------------------------------------------------------------------
    | Template name => resources/views/invoices/{name}.blade.php.
    | `paper` is [width, height] in millimetres and must match the @page size
    | declared by the template.
    */
    'default_template' => 'classic',

    'templates' => [
        'classic' => ['label' => 'Classic (BD Standard)', 'paper' => [210, 297]],
        'cmc' => ['label' => "Cox's Bazar Mobile Center-2", 'paper' => [148, 210]],
        'walton' => ['label' => 'Walton Store', 'paper' => [210, 297]],
        'realme' => ['label' => 'Realme Store', 'paper' => [210, 297]],
        'tecno' => ['label' => 'Tecno Store', 'paper' => [210, 297]],
        'oppo' => ['label' => 'OPPO Brandshop', 'paper' => [210, 297]],
    ],

    'challan' => ['view' => 'invoices.delivery-challan', 'paper' => [210, 297]],

    /*
    |--------------------------------------------------------------------------
    | PDF engine (spatie/browsershot)
    |--------------------------------------------------------------------------
    | Leave the paths null to auto-detect Chrome/Chromium/Edge, node and npm.
    */
    'pdf' => [
        'chrome_path' => env('INVOICE_CHROME_PATH'),
        'node_binary' => env('INVOICE_NODE_BINARY'),
        'npm_binary' => env('INVOICE_NPM_BINARY'),
        'node_modules_path' => env('INVOICE_NODE_MODULES_PATH', base_path()),
        'no_sandbox' => (bool) env('INVOICE_CHROME_NO_SANDBOX', false),
        'timeout' => (int) env('INVOICE_PDF_TIMEOUT', 60),
    ],

    'fonts' => [
        'bengali' => resource_path('fonts/NotoSansBengali.ttf'),
        'display' => resource_path('fonts/Oswald.ttf'),
    ],

];
