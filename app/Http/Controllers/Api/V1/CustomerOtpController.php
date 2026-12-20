<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Customer;
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\{DB, Hash};
use Illuminate\Support\Str;

class CustomerOtpController extends Controller
{
    public function requestCode(Request $request, string $slug): JsonResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:30']]);
        $phone = trim($data['phone']);
        $business = Business::query()->where('slug', $slug)->where('status', 'active')->firstOrFail();

        // El código se muestra en la propia pantalla; no se utiliza ningún proveedor SMS.
        $code = (string) random_int(100000, 999999);
        $id = DB::table('otp_codes')->insertGetId([
            'business_id' => $business->id,
            'phone' => $phone,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(5),
            'attempts' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('otp_codes')
            ->where('business_id', $business->id)
            ->where('phone', $phone)
            ->where('id', '<>', $id)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now(), 'updated_at' => now()]);

        return response()->json([
            'message' => 'Código generado. Ingrésalo en esta pantalla; vence en 5 minutos.',
            'verification_code' => $code,
            'expires_in' => 300,
        ]);
    }

    public function verifyCode(Request $request, string $slug): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:30'],
            'code' => ['required', 'string', 'size:6'],
            'name' => ['nullable', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:190'],
        ]);
        $phone = trim($data['phone']);
        $business = Business::query()->where('slug', $slug)->where('status', 'active')->firstOrFail();

        return DB::transaction(function () use ($data, $business, $phone) {
            $otp = DB::table('otp_codes')
                ->where('business_id', $business->id)
                ->where('phone', $phone)
                ->whereNull('consumed_at')
                ->where('expires_at', '>', now())
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if (!$otp || $otp->attempts >= 5) {
                return response()->json(['message' => 'Código inválido o vencido. Solicita uno nuevo.'], 422);
            }
            if (!Hash::check($data['code'], $otp->code_hash)) {
                DB::table('otp_codes')->where('id', $otp->id)->increment('attempts');
                return response()->json(['message' => 'Código inválido o vencido.'], 422);
            }

            DB::table('otp_codes')->where('id', $otp->id)->update([
                'consumed_at' => now(),
                'updated_at' => now(),
            ]);

            $customer = Customer::firstOrCreate(
                ['business_id' => $business->id, 'phone' => $phone],
                [
                    'name' => $data['name'] ?? 'Cliente',
                    'email' => $data['email'] ?? null,
                    'status' => 'active',
                    'phone_verified_at' => now(),
                ]
            );
            abort_unless($customer->status === 'active', 403, 'La cuenta del cliente está inactiva.');
            $customer->forceFill(['phone_verified_at' => now()])->save();

            DB::table('customer_qr_tokens')
                ->where('business_id', $business->id)
                ->where('customer_id', $customer->id)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now(), 'updated_at' => now()]);

            $plain = Str::random(48);
            DB::table('customer_qr_tokens')->insert([
                'business_id' => $business->id,
                'customer_id' => $customer->id,
                'token_hash' => hash('sha256', $plain),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return response()->json([
                'customer' => $customer,
                'qr_token' => $plain,
                'qr_payload' => 'HC1:' . $plain,
            ]);
        });
    }
}
