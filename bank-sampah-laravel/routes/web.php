<?php

use Illuminate\Support\Facades\Route;

// Halaman aplikasi (satu halaman, dikelola router.js lewat hash)
Route::get('/', fn () => response()->file(resource_path('frontend/index.html')));
