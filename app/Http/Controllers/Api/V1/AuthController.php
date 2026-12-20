<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'login' => ['required', 'string', 'max:190'],
            'password' => ['required', 'string', 'max:255'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $user = \App\Models\User::query()
            ->where(fn ($query) => $query->where('email', $data['login'])->orWhere('phone', $data['login']))
            ->first();

        if (!$user || !Hash::check($data['password'], $user->password) || $user->status !== 'active') {
            throw ValidationException::withMessages(['login' => ['Credenciales incorrectas o usuario inactivo.']]);
        }

        $token = $user->createToken($data['device_name'] ?? 'web')->accessToken;

        return response()->json([
            'token_type' => 'Bearer',
            'access_token' => $token,
            'user' => $user->only(['id', 'name', 'email', 'phone', 'role', 'is_superadmin']),
            'businesses' => $user->is_superadmin ? [] : $user->businesses()->wherePivot('status', 'active')->get(),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->token()->revoke();
        return response()->json(['message' => 'Sesion cerrada.']);
    }
}
