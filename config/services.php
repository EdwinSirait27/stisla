<?php

return [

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

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],
    'telegram' => [
    'bot_token' => env('TELEGRAM_BOT_TOKEN'),
    'chat_id' => env('TELEGRAM_CHAT_ID'),
],
'whatsapp' => [
    'enabled'  => env('WHATSAPP_ENABLED', false),
    'endpoint' => env('WHATSAPP_ENDPOINT'),
    'group_id' => env('WHATSAPP_GROUP_ID'),
],
'deepface' => [
    'url' => env('DEEPFACE_SERVICE_URL', 'http://192.168.10.101:5000'),
],
'api_keys' => [
      'formrequest' => env('API_KEY_FORMREQUEST'),
  ],
// Expo Push API (App\Services\PushNotifier). Token hanya perlu kalau "Enhanced push security" aktif di Expo.
'expo' => [
    'access_token' => env('EXPO_ACCESS_TOKEN'),
    // Kirim channelId Android (attendance / announcements). Aktifkan hanya setelah build aplikasi yang
    // membuat channel itu terpasang di semua HP; channel yang belum ada membuat notifikasi tidak tampil.
    'channels' => (bool) env('EXPO_PUSH_CHANNELS', false),
],



];
