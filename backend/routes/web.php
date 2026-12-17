<?php

use Illuminate\Support\Facades\Route;

// Serve Vue frontend for all non-API routes (SPA fallback)
Route::get('/{any?}', function () {
    return file_exists(public_path('index.html'))
        ? file_get_contents(public_path('index.html'))
        : response('Welcome page not built', 200);
})->where('any', '.*');

