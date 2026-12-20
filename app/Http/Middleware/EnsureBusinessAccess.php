<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureBusinessAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $businessId = $request->header('X-Business-Id') ?: $request->route('business');
        abort_unless($businessId, 400, 'Falta seleccionar el negocio.');

        $user = $request->user();
        abort_unless($user && ($user->is_superadmin || $user->businesses()
            ->where('businesses.id', $businessId)
            ->wherePivot('status', 'active')
            ->exists()), 403, 'No tienes acceso a este negocio.');

        app()->instance('currentBusinessId', (int) $businessId);
        return $next($request);
    }
}
