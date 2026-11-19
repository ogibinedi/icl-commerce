<?php

return [
    'currency' => 'IDR',

    'checkout' => [
        'ttl_minutes' => (int) env('COMMERCE_CHECKOUT_TTL_MINUTES', 60),
        'manual_proof_grace_hours' => (int) env('COMMERCE_MANUAL_PROOF_GRACE_HOURS', 24),
        'idempotency_header' => 'Idempotency-Key',
    ],

    'manual_transfer' => [
        'proof_disk' => env('COMMERCE_PROOF_DISK', 'local'),
        'bank_accounts' => [
            [
                'bank_code' => 'BCA',
                'bank_name' => 'Bank Central Asia (BCA)',
                'account_number' => env('COMMERCE_MANUAL_BCA_NUMBER', '1234567890'),
                'account_holder' => env('COMMERCE_MANUAL_BCA_HOLDER', 'PT Igoy Creative Lab'),
            ],
            [
                'bank_code' => 'MANDIRI',
                'bank_name' => 'Bank Mandiri',
                'account_number' => env('COMMERCE_MANUAL_MANDIRI_NUMBER', '0987654321'),
                'account_holder' => env('COMMERCE_MANUAL_MANDIRI_HOLDER', 'PT Igoy Creative Lab'),
            ],
        ],
    ],

    'orders' => [
        'packing_sla_hours' => (int) env('COMMERCE_PACKING_SLA_HOURS', 48),
        'auto_complete_days_after_delivery' => (int) env('COMMERCE_AUTO_COMPLETE_DAYS', 3),
    ],

    'shipping' => [
        'volumetric_divisor' => 6000,
        'destination_cache_ttl_seconds' => 86400,
        'rates_cache_ttl_seconds' => 300,
    ],

    'catalog' => [
        'default_per_page' => 20,
        'max_per_page' => 50,
        'image_max_kb' => 5120,
        'image_sizes' => [
            'thumb' => 300,
            'medium' => 800,
            'large' => 1400,
        ],
    ],

    'guest' => [
        'token_header' => 'X-Guest-Token',
        'cookie_name' => 'icl_guest_token',
        'cookie_lifetime_minutes' => 43200,
    ],

    'security' => [
        'proof_max_kb' => 5120,
        'rate_limits' => [
            'api_per_minute' => (int) env('COMMERCE_RL_API_PER_MINUTE', 60),
            'auth_per_minute' => (int) env('COMMERCE_RL_AUTH_PER_MINUTE', 10),
            'checkout_per_minute' => (int) env('COMMERCE_RL_CHECKOUT_PER_MINUTE', 10),
            'shipping_per_minute' => (int) env('COMMERCE_RL_SHIPPING_PER_MINUTE', 30),
            'guest_lookup_per_minute' => (int) env('COMMERCE_RL_GUEST_LOOKUP_PER_MINUTE', 15),
            'webhook_per_minute' => (int) env('COMMERCE_RL_WEBHOOK_PER_MINUTE', 120),
        ],
    ],
];
