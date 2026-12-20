<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
class EnsureBusinessRole {
 public function handle(Request $request,Closure $next,string ...$roles): Response {
  $user=$request->user();
  if($user?->is_superadmin)return $next($request);
  $businessId=(int)app('currentBusinessId');
  $membership=$user?->businesses()->where('businesses.id',$businessId)->wherePivot('status','active')->first();
  abort_unless($membership && in_array($membership->pivot->role,$roles,true),403,'Tu rol no tiene permiso para realizar esta operación.');
  return $next($request);
 }
}
