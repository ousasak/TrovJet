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

    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'chat_id' => env('TELEGRAM_CHAT_ID'),
    ],

    'bakong' => [
        'account_id' => env('BAKONG_ACCOUNT_ID'),
        'account_information' => env('BAKONG_ACCOUNT_INFORMATION'),
        'acquiring_bank' => env('BAKONG_ACQUIRING_BANK'),
        'mobile_number' => env('BAKONG_MOBILE_NUMBER'),
        'merchant_name' => env('BAKONG_MERCHANT_NAME', 'TrovJet'),
        'merchant_city' => env('BAKONG_MERCHANT_CITY', 'Phnom Penh'),
        'bank_name' => env('BAKONG_BANK_NAME', 'ACLEDA Bank'),
        'terminal_label' => env('BAKONG_TERMINAL_LABEL', 'POS-01'),
        'api_token' => env('BAKONG_API_TOKEN'),
        'base_url' => env('BAKONG_BASE_URL', 'https://api-bakong.nbc.gov.kh'),
        'webhook_secret' => env('BAKONG_WEBHOOK_SECRET'),
    ],

    'aba_payway' => [
        'merchant_id' => env('ABA_PAYWAY_MERCHANT_ID'),
        'api_key' => env('ABA_PAYWAY_API_KEY'),
        'base_url' => env('ABA_PAYWAY_BASE_URL', 'https://checkout-sandbox.payway.com.kh'),
        'callback_secret' => env('ABA_PAYWAY_CALLBACK_SECRET'),
    ],

    'acleda' => [
        'merchant_id' => env('ACLEDA_MERCHANT_ID'),
        'api_key' => env('ACLEDA_API_KEY'),
        'base_url' => env('ACLEDA_BASE_URL'),
        'webhook_secret' => env('ACLEDA_WEBHOOK_SECRET'),
    ],

    'wing' => [
        'merchant_id' => env('WING_MERCHANT_ID'),
        'api_key' => env('WING_API_KEY'),
        'base_url' => env('WING_BASE_URL'),
        'webhook_secret' => env('WING_WEBHOOK_SECRET'),
    ],

];
