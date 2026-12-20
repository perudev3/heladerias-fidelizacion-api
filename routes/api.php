<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\HealthController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', HealthController::class);
    Route::middleware('throttle:auth')->post('/auth/login', [AuthController::class, 'login']);

    Route::middleware(['auth:api', 'active'])->group(function (): void {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/me', fn (\Illuminate\Http\Request $request) => response()->json([
            'user' => $request->user()->only(['id', 'name', 'email', 'phone', 'role', 'is_superadmin']),
            'businesses' => $request->user()->businesses()->wherePivot('status', 'active')->get(),
        ]));
    });
});
