<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\InventoryController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::pattern('business', '[1-9][0-9]{0,17}');

Route::get('/', fn () => Inertia::render('Login'));
Route::get('/login', [AuthController::class, 'page'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/businesses/{business}', [InventoryController::class, 'dashboard']);
    Route::get('/businesses/{business}/pos', [InventoryController::class, 'pos']);
    Route::post('/businesses/{business}/receipts', [InventoryController::class, 'receive']);
    Route::post('/businesses/{business}/sales', [InventoryController::class, 'sell']);
});
