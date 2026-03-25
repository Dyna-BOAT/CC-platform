<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CheckFinanceAccess
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next)
    {
        $user = Auth::user();
        if (!$user) {
            return redirect()->route('login');
        }

        // Centralna lista uloga koje smeju da vide finansije
        $allowedRoles = (array) config('finance_sensitive_roles.roles', []);

        if (!empty($allowedRoles) && method_exists($user, 'hasAnyRole') && $user->hasAnyRole($allowedRoles)) {
            return $next($request);
        }

        // fallback: explicit check via roles relation (ako hasAnyRole nije dostupan)
        $userRoles = $user->roles?->pluck('name')->toArray() ?? [];
        if (!empty($allowedRoles) && array_intersect($userRoles, $allowedRoles)) {
            return $next($request);
        }

        return redirect()->route('dashboard')
            ->with('error', 'Nemate pristup finansijama. Proverite sa administratorom da li imate odgovarajuću ulogu.');
    }
}
