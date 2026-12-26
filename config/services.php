<?php

return [

    'languagetool' => [
        'language' => env('LANGUAGETOOL_LANGUAGE', 'en-GB'),
        'timeout' => (int) env('LANGUAGETOOL_TIMEOUT', 30),
    ],

    'ollama' => [
        'provisional' => env('OLLAMA_PROVISIONAL_PROFILE', 'original'),
        'short_context' => env('OLLAMA_SHORT_CONTEXT', true),
        'model' => env('OLLAMA_MODEL', 'llama3.1:8b'),
        'timeout' => (int) env('OLLAMA_TIMEOUT', 300),
    ],

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'rag' => [
        'url' => env('RAG_API_URL', 'http://127.0.0.1:5001'),
        'timeout' => (int) env('RAG_API_TIMEOUT', 410),
        'key' => env('RAG_API_KEY'),
    ],

];
