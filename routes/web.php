<?php

use Illuminate\Support\Facades\Route;

// API dipakai oleh tampilan React dengan sesi dan perlindungan CSRF bawaan Laravel.
Route::prefix('api')->group(base_path('routes/api.php'));

Route::view('/', 'app');
