<?php

return [
    'name' => 'AIAssistant',
    'rate_limit' => (int) env('AI_ASSISTANT_RATE_LIMIT', 60),

    // Specialist Display Names
    'specialists' => [
        'business' => ['name' => env('AI_SPECIALIST_BUSINESS_NAME', 'Salama')],
        'sales' => ['name' => env('AI_SPECIALIST_SALES_NAME', 'Jason')],
        'supply' => ['name' => env('AI_SPECIALIST_SUPPLY_NAME', 'Abdul')],
        'finance' => ['name' => env('AI_SPECIALIST_FINANCE_NAME', 'Nora')],
        'people' => ['name' => env('AI_SPECIALIST_PEOPLE_NAME', 'Maya')],
        'restaurant' => ['name' => env('AI_SPECIALIST_RESTAURANT_NAME', 'Rami')],
    ],

    // Proactive Insights Configuration
    'insights' => [
        'enabled' => (bool) env('AI_INSIGHTS_ENABLED', true),
        'max_displayed' => (int) env('AI_INSIGHTS_MAX_DISPLAYED', 10),
        'stockout_lookback_days' => (int) env('AI_STOCKOUT_LOOKBACK_DAYS', 30),
        'stockout_cover_warning_days' => (int) env('AI_STOCKOUT_COVER_WARNING_DAYS', 14),
        'slow_moving_days' => (int) env('AI_SLOW_MOVING_DAYS', 30),
        'dead_stock_days' => (int) env('AI_DEAD_STOCK_DAYS', 90),
        'expiry_warning_days' => (int) env('AI_EXPIRY_WARNING_DAYS', 30),
        'sales_decline_threshold_pct' => (float) env('AI_SALES_DECLINE_THRESHOLD_PCT', 15.0),
        'expense_increase_threshold_pct' => (float) env('AI_EXPENSE_INCREASE_THRESHOLD_PCT', 25.0),
        'inactive_customer_days' => (int) env('AI_INACTIVE_CUSTOMER_DAYS', 60),
    ],

    // Phase 3 external provider configuration. Providers remain dormant until
    // an encrypted tenant/provider record is explicitly enabled.
    'providers' => [
        'history_messages' => (int) env('AI_PROVIDER_HISTORY_MESSAGES', 8),
        'intent_resolution_enabled' => (bool) env('AI_PROVIDER_INTENT_RESOLUTION_ENABLED', true),
        'intent_history_messages' => (int) env('AI_PROVIDER_INTENT_HISTORY_MESSAGES', 6),
        'intent_max_output_tokens' => (int) env('AI_PROVIDER_INTENT_MAX_OUTPUT_TOKENS', 300),
        'openai' => [
            'base_url' => env('AI_OPENAI_BASE_URL', 'https://api.openai.com/v1'),
            'timeout_seconds' => (int) env('AI_OPENAI_TIMEOUT_SECONDS', 45),
            'max_output_tokens' => (int) env('AI_OPENAI_MAX_OUTPUT_TOKENS', 900),
        ],
    ],
];
