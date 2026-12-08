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

    // The Flask risk-scoring service (PB-24, PB-25). Laravel calls POST /score server to
    // server with the shared secret in the X-Risk-Service-Key header. The secret lives in
    // .env only (the same value as RISK_SERVICE_KEY in risk-service/.env), never in code.
    'risk' => [
        'url' => env('RISK_SERVICE_URL', 'http://127.0.0.1:5001'),
        'key' => env('RISK_SERVICE_KEY'),
        // Seconds. Scoring one application takes well under a second; a slow or hung service
        // fails the attempt and the queued job retries later, so a submission never waits on it.
        'timeout' => (int) env('RISK_SERVICE_TIMEOUT', 5),
        // PB-69: the risk service's folder and Python, for the demo tools that generate SAMPLE
        // credit reports (demo:make-credit-report, the demo seeder). Never used to serve a request.
        'path' => env('RISK_SERVICE_PATH', base_path('../risk-service')),
        'python' => env('RISK_SERVICE_PYTHON', base_path('../risk-service/.venv/bin/python')),
    ],

];
