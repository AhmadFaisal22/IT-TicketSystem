<?php

use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Controllers\CsrfCookieController;

// Both the Vite and production proxies send /api requests to Laravel. Use
// Sanctum's own controller and the same web middleware as /sanctum/csrf-cookie.
Route::get('/api/auth/csrf-cookie', [CsrfCookieController::class, 'show']);

// API-only backend: the SPA is served by nginx, so this is just a liveness response.
Route::get('/', fn () => response()->json(['status' => 'ok']));
