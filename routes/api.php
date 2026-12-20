<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CustomerOtpController;
use App\Http\Controllers\Api\V1\CustomerPortalController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\LoyaltyController;
use App\Models\Business;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', HealthController::class);

    Route::get('/public/{slug}', [CustomerPortalController::class, 'business']);
    Route::middleware('throttle:auth')->prefix('public/{slug}')->group(function (): void {
        Route::post('/otp/request', [CustomerOtpController::class, 'requestCode']);
        Route::post('/otp/verify', [CustomerOtpController::class, 'verifyCode']);
    });
    Route::middleware(['customer.session'])->prefix('customer')->group(function (): void {
        Route::get('/me', [CustomerPortalController::class, 'dashboard']);
        Route::post('/logout', [CustomerPortalController::class, 'logout']);
    });

    Route::middleware('throttle:auth')->post('/auth/login', [AuthController::class, 'login']);

    Route::middleware(['auth:api', 'active'])->group(function (): void {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::patch('/auth/profile', function (Request $request) {
            $user = $request->user();
            $data = $request->validate([
                'name' => 'sometimes|required|string|max:150',
                'email' => ['sometimes','required','email',Rule::unique('users','email')->ignore($user->id)],
                'password' => 'sometimes|required|string|min:8',
            ]);
            if (isset($data['password'])) $data['password'] = Hash::make($data['password']);
            $user->update($data);
            return response()->json($user->only(['id','name','email','phone','role','is_superadmin']));
        });
        Route::get('/me', function (Request $request) {
            return response()->json([
                'user' => $request->user()->only(['id', 'name', 'email', 'phone', 'role', 'is_superadmin']),
                'businesses' => $request->user()->is_superadmin
                    ? Business::where('status', 'active')->get()
                    : $request->user()->businesses()->wherePivot('status', 'active')->get(),
            ]);
        });

        Route::middleware('superadmin')->prefix('admin')->group(function (): void {
            Route::get('/dashboard', fn () => response()->json([
                'businesses' => Business::count(),
                'active_businesses' => Business::where('status', 'active')->count(),
                'administrators' => User::where('role', 'business_admin')->count(),
                'customers' => DB::table('customers')->count(),
            ]));
            Route::get('/businesses', fn () => Business::withCount('branches')
                ->with(['branches', 'users' => fn ($q) => $q->where('business_user.role', 'business_admin')->select('users.id','users.name','users.email','users.phone','users.status')])
                ->latest()->paginate(30));
            Route::post('/businesses', function (Request $request) {
                $request->merge(['slug' => Str::slug((string) ($request->input('slug') ?: $request->input('name')))]);
                $data = $request->validate([
                    'name' => 'required|string|max:150',
                    'slug' => 'required|string|max:150|alpha_dash|unique:businesses,slug',
                    'email' => 'nullable|email',
                    'phone' => 'nullable|string|max:30',
                    'legal_name' => 'nullable|string|max:190',
                    'tax_id' => 'nullable|string|max:30',
                    'branch_name' => 'required|string|max:150',
                    'admin_name' => 'required|string|max:150',
                    'admin_email' => 'required|email|unique:users,email',
                    'admin_phone' => 'nullable|string|max:30|unique:users,phone',
                    'admin_password' => 'required|string|min:8|max:255',
                ]);
                return DB::transaction(function () use ($data) {
                    $business = Business::create(collect($data)->only(['name','slug','email','phone','legal_name','tax_id'])->all());
                    $business->branches()->create(['name' => $data['branch_name'], 'code' => 'PRINCIPAL']);
                    $admin = User::create([
                        'name' => $data['admin_name'], 'email' => $data['admin_email'],
                        'phone' => $data['admin_phone'] ?? null, 'password' => Hash::make($data['admin_password']),
                        'role' => 'business_admin', 'status' => 'active',
                    ]);
                    $admin->businesses()->attach($business->id, ['role' => 'business_admin', 'status' => 'active']);
                    return response()->json([
                        'business' => $business->load('branches'),
                        'administrator' => $admin->only(['id','name','email','phone','role','status']),
                    ], 201);
                });
            });
            Route::get('/businesses/{business}', fn (Business $business) => response()->json($business->load('branches','users')));
            Route::patch('/businesses/{business}', function (Request $request, Business $business) {
                $data = $request->validate([
                    'name' => 'sometimes|required|string|max:150',
                    'slug' => ['sometimes','required','string','max:150','alpha_dash',Rule::unique('businesses','slug')->ignore($business->id)],
                    'legal_name' => 'sometimes|nullable|string|max:190',
                    'tax_id' => 'sometimes|nullable|string|max:30',
                    'email' => 'sometimes|nullable|email|max:190',
                    'phone' => 'sometimes|nullable|string|max:30',
                    'status' => ['sometimes', Rule::in(['active','inactive'])],
                    'branch_name' => 'sometimes|required|string|max:150',
                    'admin_name' => 'sometimes|required|string|max:150',
                    'admin_email' => 'sometimes|required|email|max:190',
                    'admin_phone' => 'sometimes|nullable|string|max:30',
                    'admin_password' => 'sometimes|nullable|string|min:8|max:255',
                ]);
                return DB::transaction(function () use ($data, $business) {
                    $businessData = collect($data)->only(['name','slug','legal_name','tax_id','email','phone','status'])->all();
                    $business->update($businessData);
                    if (isset($data['branch_name'])) {
                        $branch = $business->branches()->where('code', 'PRINCIPAL')->first();
                        if ($branch) $branch->update(['name' => $data['branch_name']]);
                        else $business->branches()->create(['name' => $data['branch_name'], 'code' => 'PRINCIPAL']);
                    }
                    $admin = $business->users()->wherePivot('role', 'business_admin')->first();
                    if (isset($data['admin_name']) || isset($data['admin_email']) || array_key_exists('admin_phone', $data) || !empty($data['admin_password'])) {
                        if ($admin) {
                            $adminData = [];
                            if (isset($data['admin_name'])) $adminData['name'] = $data['admin_name'];
                            if (isset($data['admin_email'])) {
                                validator(['email' => $data['admin_email']], ['email' => ['required','email',Rule::unique('users','email')->ignore($admin->id)]])->validate();
                                $adminData['email'] = $data['admin_email'];
                            }
                            if (array_key_exists('admin_phone', $data)) {
                                validator(['phone' => $data['admin_phone']], ['phone' => ['nullable','string','max:30',Rule::unique('users','phone')->ignore($admin->id)]])->validate();
                                $adminData['phone'] = $data['admin_phone'];
                            }
                            if (!empty($data['admin_password'])) $adminData['password'] = Hash::make($data['admin_password']);
                            if ($adminData) $admin->update($adminData);
                        } else {
                            validator($data, [
                                'admin_name' => 'required|string|max:150',
                                'admin_email' => 'required|email|unique:users,email',
                                'admin_password' => 'required|string|min:8|max:255',
                                'admin_phone' => 'nullable|string|max:30|unique:users,phone',
                            ])->validate();
                            $admin = User::create([
                                'name' => $data['admin_name'], 'email' => $data['admin_email'],
                                'phone' => $data['admin_phone'] ?? null, 'password' => Hash::make($data['admin_password']),
                                'role' => 'business_admin', 'status' => 'active',
                            ]);
                            $admin->businesses()->attach($business->id, ['role' => 'business_admin', 'status' => 'active']);
                        }
                    }
                    return response()->json($business->load(['branches', 'users']));
                });
            });

            Route::get('/administrators', function () {
                return User::whereHas('businesses', fn ($q) => $q->where('business_user.role', 'business_admin'))
                    ->with(['businesses' => fn ($q) => $q->select('businesses.id','businesses.name','businesses.slug')])
                    ->get()->map(fn ($u) => [
                        'id'=>$u->id,'name'=>$u->name,'email'=>$u->email,'phone'=>$u->phone,
                        'status'=>$u->status,'businesses'=>$u->businesses,
                    ]);
            });
            Route::post('/administrators', function (Request $request) {
                $d = $request->validate([
                    'business_id'=>'required|exists:businesses,id','name'=>'required|string|max:150',
                    'email'=>'required|email|unique:users,email','phone'=>'nullable|string|max:30|unique:users,phone',
                    'password'=>'required|string|min:8','status'=>['sometimes',Rule::in(['active','inactive'])],
                ]);
                return DB::transaction(function () use ($d) {
                    $u=User::create(['name'=>$d['name'],'email'=>$d['email'],'phone'=>$d['phone']??null,
                        'password'=>Hash::make($d['password']),'role'=>'business_admin','status'=>$d['status']??'active']);
                    $u->businesses()->attach($d['business_id'],['role'=>'business_admin','status'=>'active']);
                    return response()->json($u->only(['id','name','email','phone','role','status']),201);
                });
            });
            Route::patch('/administrators/{user}', function (Request $request, User $user) {
                abort_if($user->is_superadmin,403,'No se puede modificar una cuenta superadministradora desde este módulo.');
                $d=$request->validate([
                    'name'=>'sometimes|required|string|max:150','email'=>['sometimes','required','email',Rule::unique('users','email')->ignore($user->id)],
                    'phone'=>['sometimes','nullable','string','max:30',Rule::unique('users','phone')->ignore($user->id)],
                    'password'=>'sometimes|required|string|min:8','status'=>['sometimes',Rule::in(['active','inactive'])],
                    'business_id'=>'sometimes|required|exists:businesses,id',
                ]);
                return DB::transaction(function () use ($d,$user) {
                    $data=collect($d)->only(['name','email','phone','status'])->all();
                    if(isset($d['password']))$data['password']=Hash::make($d['password']);
                    $user->update($data);
                    if(isset($d['business_id'])){
                        $user->businesses()->sync([$d['business_id']=>['role'=>'business_admin','status'=>'active']]);
                    }
                    return response()->json($user->only(['id','name','email','phone','role','status']));
                });
            });
        });

        Route::middleware('business')->prefix('business')->group(function (): void {
            Route::get('/dashboard', [LoyaltyController::class, 'dashboard']);
            Route::get('/customers', [LoyaltyController::class, 'customers']);
            Route::middleware('business.role:business_admin,manager')->post('/customers', [LoyaltyController::class, 'createCustomer']);
            Route::get('/customers/{id}', [LoyaltyController::class, 'customerDetail']);
            Route::middleware('business.role:business_admin,manager')->put('/customers/{id}', [LoyaltyController::class, 'updateCustomer']);
            Route::middleware('business.role:business_admin,manager')->post('/customers/{id}/qr', [LoyaltyController::class, 'issueQr']);
            Route::get('/customers/{id}/cycles', [LoyaltyController::class, 'customerCycles']);
            Route::middleware('business.role:business_admin,manager')->post('/customers/{id}/cycles/activate', [LoyaltyController::class, 'activateCycle']);
            Route::post('/qr/scan', [LoyaltyController::class, 'scanQr']);
            Route::get('/purchases', [LoyaltyController::class, 'purchases']);
            Route::post('/purchases', [LoyaltyController::class, 'createPurchase']);
            Route::post('/redemptions', [LoyaltyController::class, 'redeem']);
            Route::get('/redemptions', [LoyaltyController::class, 'redemptions']);
            Route::middleware('business.role:business_admin,manager')->get('/audit', [LoyaltyController::class, 'auditLogs']);
            Route::get('/programs', [LoyaltyController::class, 'programs']);
            Route::get('/products', [LoyaltyController::class, 'products']);
            Route::get('/branches', [LoyaltyController::class, 'branches']);
            Route::get('/rewards', [LoyaltyController::class, 'rewards']);

            Route::middleware('business.role:business_admin,manager')->group(function (): void {
                Route::get('/profile', [LoyaltyController::class, 'businessProfile']);
                Route::patch('/profile', [LoyaltyController::class, 'updateBusinessProfile']);
                Route::get('/products/manage', [LoyaltyController::class, 'products']);
                Route::post('/products', [LoyaltyController::class, 'saveProduct']);
                Route::put('/products/{id}', [LoyaltyController::class, 'saveProduct']);
                Route::post('/programs', [LoyaltyController::class, 'saveProgram']);
                Route::put('/programs/{id}', [LoyaltyController::class, 'saveProgram']);
                Route::post('/branches', [LoyaltyController::class, 'saveBranch']);
                Route::put('/branches/{id}', [LoyaltyController::class, 'saveBranch']);
                Route::post('/rewards', [LoyaltyController::class, 'saveReward']);
                Route::put('/rewards/{id}', [LoyaltyController::class, 'saveReward']);
                Route::get('/staff', [LoyaltyController::class, 'staff']);
                Route::put('/staff/{id}', [LoyaltyController::class, 'updateStaff']);
            });
            Route::middleware('business.role:business_admin')->group(function (): void {
                Route::post('/staff', [LoyaltyController::class, 'createStaff']);
                Route::post('/purchases/{id}/reverse', [LoyaltyController::class, 'reversePurchase']);
                Route::post('/cycles/{id}/adjust', [LoyaltyController::class, 'adjustCycle']);
            });
        });
    });
});
