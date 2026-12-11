<?php

// Include from routes/api.php:  require __DIR__ . '/api_id_verification.php';

use App\Http\Controllers\Api\Mobile\Auth\MobileIdVerificationController;
use Illuminate\Support\Facades\Route;

Route::post('/mobile/face/id-verification', [MobileIdVerificationController::class, 'store'])
    ->middleware('throttle:5,1');
