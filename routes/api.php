<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\SaleEventController;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login',    [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::apiResource('products',    ProductController::class)->only(['index', 'show']);
    Route::apiResource('sale-events', SaleEventController::class)->only(['index', 'show']);

    Route::post('/orders',            [OrderController::class, 'store']);
    Route::get('/orders/{order}',     [OrderController::class, 'show']);
    Route::get('/dashboard',          [OrderController::class, 'dashboard']);
});
