<?php

return [
    'lan_from_server' => (bool) env('PRINT_LAN_FROM_SERVER', true),

    'bridge' => [
        'enabled' => (bool) env('PRINTBRIDGE_ENABLED', false),
        'url' => env('PRINTBRIDGE_URL', 'http://127.0.0.1:40213'),
        'cashier_printer' => env('PRINTBRIDGE_CASHIER_PRINTER', 'Kasir'),
        'kitchen_printer' => env('PRINTBRIDGE_KITCHEN_PRINTER', 'Dapur'),
        'transport' => env('PRINTBRIDGE_TRANSPORT', 'intent'),
        'cashier_transport' => env('PRINTBRIDGE_CASHIER_TRANSPORT', 'intent'),
        'kitchen_transport' => env('PRINTBRIDGE_KITCHEN_TRANSPORT', 'http'),
        'cashier_package' => env('PRINTBRIDGE_CASHIER_PACKAGE', 'ru.a402d.rawbtprinter'),
        'kitchen_package' => env('PRINTBRIDGE_KITCHEN_PACKAGE', 'hr.exebot.printbridge'),
        'route' => env('PRINTBRIDGE_ROUTE', 'printer'),
        'cashier_format' => env('PRINTBRIDGE_CASHIER_FORMAT', '58'),
        'kitchen_format' => env('PRINTBRIDGE_KITCHEN_FORMAT', '58'),
        'raw_content_type' => env('PRINTBRIDGE_RAW_CONTENT_TYPE', 'application/octet-stream'),
    ],
];
