<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\DataController;
use App\Http\Controllers\WithdrawalRequestController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:20,15');
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:5,1');

Route::middleware(['auth:sanctum', 'can:view-customer-account'])
    ->controller(AccountController::class)
    ->group(function () {
        Route::get('/account', 'show');
        Route::put('/account/profile', 'updateProfile');
        Route::put('/account/password', 'updatePassword');
        Route::put('/account/goal', 'updateGoal');
        Route::patch('/account/notifications/{notification}/read', 'markNotificationRead');
        Route::post('/account/withdrawal-requests', [WithdrawalRequestController::class, 'store']);
    });

Route::middleware(['auth:sanctum', 'can:manage-bank-data'])->group(function () {
    Route::get('/data', [DataController::class, 'show']);
    Route::put('/data', [DataController::class, 'update']);
    Route::get('/admin/withdrawal-requests', [WithdrawalRequestController::class, 'index']);
    Route::patch('/admin/withdrawal-requests/{withdrawalRequest}', [WithdrawalRequestController::class, 'review']);
});
