<?php

namespace App\Http\Middleware;

use App\Models\Business;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureBusinessAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $businessId = $request->header('X-Business-Id') ?: $request->route('business');
        abort_unless($businessId, 400, 'Falta seleccionar el negocio.');

        $business = Business::whereKey($businessId)->where('status', 'active')->first();
        abort_unless($business, 404, 'Negocio no encontrado o inactivo.');

        $user = $request->user();
        abort_unless($user && ($user->is_superadmin || $user->businesses()
            ->where('businesses.id', $businessId)
            ->wherePivot('status', 'active')
            ->exists()), 403, 'No tienes acceso a este negocio.');

        app()->instance('currentBusinessId', (int) $businessId);
        return $next($request);
    }
}
