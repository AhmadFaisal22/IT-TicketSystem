<?php

return [

    // Microsoft 365 sign-in (optional). It stays off until AZURE_TENANT_ID is
    // the company's own tenant id: "common" would accept any Microsoft account.
    // Only addresses on the REGISTRATION_DOMAINS domains are let in.
    'azure' => [
        'client_id'     => env('AZURE_CLIENT_ID'),
        'client_secret' => env('AZURE_CLIENT_SECRET'),
        // Microsoft sends the browser back to the SPA, which hands the code to the API.
        'redirect'      => env('AZURE_REDIRECT_URI')
            ?: rtrim((string) env('FRONTEND_URL', 'http://localhost:5173'), '/') . '/auth/callback',
        'tenant'        => env('AZURE_TENANT_ID'),
    ],

    // Virus scanning of uploads. Leave CLAMAV_HOST empty to turn scanning off;
    // once it is set, an upload is refused whenever clamd cannot be reached.
    'clamav' => [
        'host'    => env('CLAMAV_HOST'),
        'port'    => (int) env('CLAMAV_PORT', 3310),
        'timeout' => (int) env('CLAMAV_TIMEOUT', 30),
    ],

];
