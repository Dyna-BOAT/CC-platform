<?php

namespace App\Http\Middleware;

use App\Support\UgovorInvestitorAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CheckUgovorInvestitorAccess
{
    public function handle(Request $request, Closure $next)
    {
        $user = Auth::user();
        if (!$user) {
            return redirect()->route('login');
        }

        if (UgovorInvestitorAccess::canAccess($user)) {
            return $next($request);
        }

        abort(403, 'Nemate pristup ugovorima sa investitorom.');
    }
}
