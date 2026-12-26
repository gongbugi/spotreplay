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

    // GCP. 비밀값은 여기 적지 않는다 (작성 Claude, 이해 확인 본인 (통과), 2026-12-26)
    'gcp' => [
        'project' => env('GCP_PROJECT', 'spotreplay'),
        'raw_bucket' => env('GCP_RAW_BUCKET', 'spotreplay-raw-spotreplay'),
        // PC에서만 명령마다 넘긴다 (P1). VM에서는 비어 있고 메타데이터 서버를 쓴다
        'access_token' => env('GCP_ACCESS_TOKEN'),
    ],

];
