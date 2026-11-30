<?php

use Illuminate\Support\Facades\Route;

// The Vue SPA is built into public/app (`npm run build:laravel` in /frontend).
// Static assets are served directly; every other /app/* path (including
// /app/index.html, which the service worker precaches) gets the SPA shell so
// client-side routes deep-link correctly. The shell is stored as spa.html so
// no web server mistakes /app/ for a static directory index.
Route::get('/', fn () => redirect('/app/index.html')); // SPA router normalises this to /app/

// Public user guide (also available inside the app under Help).
Route::get('/help', fn () => redirect('/app/help/index.html'));

Route::get('/app/{any?}', function () {
    $index = public_path('app/spa.html');
    abort_unless(is_file($index), 404, 'Frontend not built. Run `npm run build:laravel` in /frontend.');

    return response()->file($index, ['Cache-Control' => 'no-cache']);
})->where('any', '.*');
