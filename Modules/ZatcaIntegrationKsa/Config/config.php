<?php

return [
    'name' => 'ZatcaIntegrationKsa',
    'engine' => 'corecave',
    'package_version' => '1.2.0',
    'production_enabled' => (bool) env('ZATCA_PRODUCTION_ENABLED', false),
    // Deliberately off until the coordinated UI/refund/stock rollout is verified.
    'adjusted_returns_enabled' => false,
    // Remains off until UI, payment, print and deployment acceptance is complete.
    'adjusted_sales_enabled' => false,
    // Category-aware checkout awaits return/charge/buyer/entry-point acceptance.
    'categorized_sales_enabled' => false,
    'categorized_returns_enabled' => false,
    // Fractional categorized item credits require separate versioned history/release acceptance.
    'fractional_categorized_returns_enabled' => false,
    // Fractional item-plus-charge credits remain disabled until transactional and authority acceptance.
    'fractional_categorized_charge_returns_enabled' => false,
    // Version-4 mixed-category charge sales remain off pending full release acceptance.
    'categorized_charges_enabled' => false,
    // Version-4 credits remain off until fractional and deployment acceptance is complete.
    'categorized_charge_returns_enabled' => false,
    // Charge returns, remaining entry points and release acceptance are not complete.
    'adjusted_charges_enabled' => false,
    'adjusted_charge_returns_enabled' => false,
    'timezone' => 'Asia/Riyadh',
    // Separate from the application's cache: array/null stores cannot serialize
    // invoice requests across PHP processes. Multi-node deployments need a
    // shared database/Redis store instead of this single-server file default.
    'processing_lock_store' => env('ZATCA_LOCK_STORE', 'file'),
    'processing_lock_seconds' => 180,
    'processing_lock_wait_seconds' => 120,
    'retry' => [
        'batch_size' => 50,
        'max_attempts' => 12,
        'minimum_delay_seconds' => 60,
        'maximum_delay_seconds' => 21600,
        'stale_after_seconds' => 300,
    ],
    'http' => [
        'timeout' => 30,
        'connect_timeout' => 10,
        'retries' => 2,
        'retry_delay' => 1000,
        'verify_ssl' => true,
        'api_version' => 'V2',
    ],
];
