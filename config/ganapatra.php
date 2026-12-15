<?php

return [
    'owner' => [
        'email' => env('OWNER_EMAIL', 'owner@ganapatra.local'),
        'password' => env('OWNER_PASSWORD', 'GantiSaya#2026'),
    ],

    'catalog' => [
        'low_stock_threshold' => (int) env('CATALOG_LOW_STOCK_THRESHOLD', 2),
    ],

    'landing' => [
        'gallery_limit' => 8,
    ],
];
