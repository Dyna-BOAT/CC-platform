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
        $userRoles = Auth::user()->roles->pluck('name')->toArray();
        // dd($userRoles);
        $allowedRoles = ['superadmin', 'admin', 'izvrsni', 'tehnicki'];
        // dd(array_intersect($userRoles, $allowedRoles));

        if ($user && array_intersect($userRoles, $allowedRoles))
        {
            return $next($request);
        }

        return redirect()->route('dashboard')->with('error', 'Nemate pristup ovoj stranici. Proverite sa administratorom da li imate odgovarajuću ulogu '. $user->role);
    }
}
