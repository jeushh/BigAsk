<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\InventoryController;
use Illuminate\Support\Facades\Route;

Route::pattern('business', '[1-9][0-9]{0,17}');

Route::prefix('v1')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/businesses', [InventoryController::class, 'businesses']);
        Route::get('/businesses/{business}/products', [InventoryController::class, 'catalog']);
        Route::post('/businesses/{business}/receipts', [InventoryController::class, 'receive']);
        Route::post('/businesses/{business}/sales', [InventoryController::class, 'sell']);
    });
});
