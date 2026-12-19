<?php

use Illuminate\Support\Facades\Route;

// The app itself is the Next.js frontend; this server only answers /api.
Route::get('/', fn () => response()->json(['name' => config('app.name'), 'api' => url('/api')]));
