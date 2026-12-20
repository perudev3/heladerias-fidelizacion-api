<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CustomerOtpController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\LoyaltyController;
use App\Models\Business;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', HealthController::class);
    Route::middleware('throttle:auth')->prefix('public/{slug}')->group(function (): void {
        Route::post('/otp/request', [CustomerOtpController::class, 'requestCode']);
        Route::post('/otp/verify', [CustomerOtpController::class, 'verifyCode']);
    });
    Route::middleware('throttle:auth')->post('/auth/login', [AuthController::class, 'login']);

    Route::middleware(['auth:api', 'active'])->group(function (): void {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/me', function (Request $request) {
            return response()->json([
                'user' => $request->user()->only(['id', 'name', 'email', 'phone', 'role', 'is_superadmin']),
                'businesses' => $request->user()->is_superadmin
                    ? Business::where('status', 'active')->get()
                    : $request->user()->businesses()->wherePivot('status', 'active')->get(),
            ]);
        });

        Route::middleware('superadmin')->prefix('admin')->group(function (): void {
            Route::get('/businesses', fn () => Business::withCount('branches')->latest()->paginate(30));
            Route::post('/businesses', function (Request $request) {
                $request->merge([
                    'slug' => Str::slug((string) ($request->input('slug') ?: $request->input('name'))),
                ]);
                $data = $request->validate([
                    'name' => 'required|string|max:150',
                    'slug' => 'required|string|max:150|alpha_dash|unique:businesses,slug',
                    'email' => 'nullable|email',
                    'phone' => 'nullable|string|max:30',
                    'legal_name' => 'nullable|string|max:190',
                    'tax_id' => 'nullable|string|max:30',
                    'branch_name' => 'required|string|max:150',
                ]);
                return DB::transaction(function () use ($data) {
                    $business = Business::create(collect($data)->except('branch_name')->all());
                    $business->branches()->create(['name' => $data['branch_name'], 'code' => 'PRINCIPAL']);
                    return response()->json($business->load('branches'), 201);
                });
            });
            Route::get('/businesses/{business}', fn (Business $business) => response()->json($business->load('branches')));
            Route::patch('/businesses/{business}', function (Request $request, Business $business) {
                $data = $request->validate([
                    'name' => 'sometimes|string|max:150',
                    'email' => 'nullable|email',
                    'phone' => 'nullable|string|max:30',
                    'status' => ['sometimes', Rule::in(['active', 'inactive'])],
                ]);
                $business->update($data);
                return response()->json($business);
            });
        });

        Route::middleware('business')->prefix('business')->group(function (): void {
            Route::get('/dashboard', [LoyaltyController::class, 'dashboard']);
            Route::get('/customers', [LoyaltyController::class, 'customers']);
            Route::post('/customers', [LoyaltyController::class, 'createCustomer']);
            Route::get('/customers/{id}', [LoyaltyController::class, 'customerDetail']);
            Route::put('/customers/{id}', [LoyaltyController::class, 'updateCustomer']);
            Route::post('/customers/{id}/qr', [LoyaltyController::class, 'issueQr']);
            Route::get('/customers/{id}/cycles', [LoyaltyController::class, 'customerCycles']);
            Route::post('/customers/{id}/cycles/activate', [LoyaltyController::class, 'activateCycle']);
            Route::post('/qr/scan', [LoyaltyController::class, 'scanQr']);
            Route::get('/purchases', [LoyaltyController::class, 'purchases']);
            Route::post('/purchases', [LoyaltyController::class, 'createPurchase']);
            Route::post('/redemptions', [LoyaltyController::class, 'redeem']);
            Route::get('/redemptions', [LoyaltyController::class, 'redemptions']);
            Route::get('/audit', [LoyaltyController::class, 'auditLogs']);

            Route::get('/programs', [LoyaltyController::class, 'programs']);
            Route::get('/branches', [LoyaltyController::class, 'branches']);
            Route::get('/rewards', [LoyaltyController::class, 'rewards']);

            Route::middleware('business.role:business_admin,manager')->group(function (): void {
                Route::get('/profile', [LoyaltyController::class, 'businessProfile']);
                Route::patch('/profile', [LoyaltyController::class, 'updateBusinessProfile']);
                Route::post('/programs', [LoyaltyController::class, 'saveProgram']);
                Route::put('/programs/{id}', [LoyaltyController::class, 'saveProgram']);
                Route::post('/branches', [LoyaltyController::class, 'saveBranch']);
                Route::put('/branches/{id}', [LoyaltyController::class, 'saveBranch']);
                Route::post('/rewards', [LoyaltyController::class, 'saveReward']);
                Route::put('/rewards/{id}', [LoyaltyController::class, 'saveReward']);
                Route::get('/staff', [LoyaltyController::class, 'staff']);
            });
            Route::middleware('business.role:business_admin')->group(function (): void {
                Route::post('/staff', [LoyaltyController::class, 'createStaff']);
                Route::post('/purchases/{id}/reverse', [LoyaltyController::class, 'reversePurchase']);
                Route::post('/cycles/{id}/adjust', [LoyaltyController::class, 'adjustCycle']);
            });
        });
    });
});
