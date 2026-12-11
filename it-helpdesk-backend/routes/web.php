<?php

use Illuminate\Support\Facades\Route;

// API-only backend: the SPA is served by nginx, so this is just a liveness response.
Route::get('/', fn () => response()->json(['status' => 'ok']));
