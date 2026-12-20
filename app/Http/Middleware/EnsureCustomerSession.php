<?php

namespace App\\Http\\Middleware;

use Closure;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Symfony\\Component\\HttpFoundation\\Response;

class EnsureCustomerSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $plain = (string) $request->bearerToken();
        abort_unless($plain !== '', 401, 'Inicia sesión como cliente.');

        $session = DB::table('customer_sessions')
            ->where('token_hash', hash('sha256', $plain))
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->first();

        abort_unless($session, 401, 'La sesión de cliente venció. Ingresa nuevamente.');

        $customer = \\App\\Models\\Customer::query()
            ->where('business_id', $session->business_id)
            ->where('status', 'active')
            ->find($session->customer_id);

        abort_unless($customer, 403, 'La cuenta de cliente está inactiva.');
        $request->attributes->set('customer', $customer);
        $request->attributes->set('customer_session_id', $session->id);

        return $next($request);
    }
}
