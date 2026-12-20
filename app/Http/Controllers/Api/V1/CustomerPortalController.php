<?php

namespace App\\Http\\Controllers\\Api\\V1;

use App\\Http\\Controllers\\Controller;
use App\\Models\\Business;
use App\\Models\\Customer;
use App\\Models\\LoyaltyCycle;
use App\\Models\\Purchase;
use App\\Models\\Redemption;
use App\\Models\\Reward;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Str;

class CustomerPortalController extends Controller
{
    public function business(string $slug): JsonResponse
    {
        $business = Business::query()->where('slug', $slug)->where('status', 'active')->firstOrFail();

        return response()->json([
            'business' => $business->only(['id', 'name', 'slug', 'settings']),
            'programs' => DB::table('loyalty_programs')
                ->where('business_id', $business->id)
                ->where('is_active', true)
                ->select('id', 'name', 'description', 'stamps_per_reward', 'earning_type')
                ->get(),
        ]);
    }

    public function dashboard(Request $request): JsonResponse
    {
        /** @var Customer $customer */
        $customer = $request->attributes->get('customer');
        $business = Business::findOrFail($customer->business_id);

        $cycles = LoyaltyCycle::with('program')
            ->where('business_id', $customer->business_id)
            ->where('customer_id', $customer->id)
            ->latest('cycle_number')
            ->get();

        $qr = DB::table('customer_qr_tokens')
            ->where('business_id', $customer->business_id)
            ->where('customer_id', $customer->id)
            ->whereNull('revoked_at')
            ->latest('id')
            ->first();

        return response()->json([
            'business' => $business->only(['name', 'slug']),
            'customer' => $customer->only(['id', 'name', 'phone', 'email']),
            'qr_payload' => $qr ? 'HC1:' . $this->plainQrUnavailable() : null,
            'cycles' => $cycles,
            'purchases' => Purchase::with('branch:id,name', 'program:id,name')
                ->where('business_id', $customer->business_id)
                ->where('customer_id', $customer->id)->latest()->limit(30)->get(),
            'movements' => DB::table('loyalty_movements')
                ->where('business_id', $customer->business_id)
                ->where('customer_id', $customer->id)->latest()->limit(50)->get(),
            'redemptions' => Redemption::with('reward:id,name,description')
                ->where('business_id', $customer->business_id)
                ->where('customer_id', $customer->id)->latest()->limit(30)->get(),
            'rewards' => Reward::where('business_id', $customer->business_id)
                ->where('is_active', true)->get(),
        ]);
    }

    private function plainQrUnavailable(): string
    {
        return '';
    }

    public function logout(Request $request): JsonResponse
    {
        $id = $request->attributes->get('customer_session_id');
        DB::table('customer_sessions')->where('id', $id)->update([
            'revoked_at' => now(), 'updated_at' => now(),
        ]);
        return response()->json(['message' => 'Sesión cerrada.']);
    }
}
