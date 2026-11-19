<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'midtrans' => [
        'is_production' => (bool) env('MIDTRANS_IS_PRODUCTION', false),
        'server_key' => (string) env('MIDTRANS_SERVER_KEY', ''),
        'client_key' => (string) env('MIDTRANS_CLIENT_KEY', ''),
        'snap_base_url' => env('MIDTRANS_SNAP_BASE_URL'),
        'connect_timeout_seconds' => (int) env('MIDTRANS_CONNECT_TIMEOUT', 5),
        'timeout_seconds' => (int) env('MIDTRANS_TIMEOUT', 15),
    ],

    'shipping' => [
        'driver' => env('SHIPPING_GATEWAY', 'api_co_id'),
    ],

    'api_co_id' => [
        'api_key' => (string) env('API_CO_ID_API_KEY', ''),
        'base_url' => rtrim((string) env('API_CO_ID_BASE_URL', 'https://use.api.co.id'), '/'),
        'weight_unit' => strtolower((string) env('API_CO_ID_WEIGHT_UNIT', 'kg')),
        'default_origin_district_code' => env('API_CO_ID_DEFAULT_ORIGIN_DISTRICT_CODE'),
        'connect_timeout_seconds' => (int) env('API_CO_ID_CONNECT_TIMEOUT', 5),
        'timeout_seconds' => (int) env('API_CO_ID_TIMEOUT', 10),
    ],

    'rajaongkir' => [
        'api_key' => (string) env('RAJAONGKIR_API_KEY', ''),
        'base_url' => rtrim((string) env('RAJAONGKIR_BASE_URL', 'https://rajaongkir.komerce.id/api/v1'), '/'),
        'default_couriers' => ['jne', 'sicepat', 'jnt', 'pos', 'tiki'],
        'connect_timeout_seconds' => (int) env('RAJAONGKIR_CONNECT_TIMEOUT', 5),
        'timeout_seconds' => (int) env('RAJAONGKIR_TIMEOUT', 10),
    ],

];
