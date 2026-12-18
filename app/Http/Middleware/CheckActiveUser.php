<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\Auth;

class CheckActiveUser
{
    public function handle($request, Closure $next)
    {
        if (Auth::check() && !Auth::user()->active) {
            Auth::logout();
            return redirect()->route('login')->withErrors(['inactive' => 'Tu cuenta está inactiva. Contacte al administrador.']);
        }

        return $next($request);
    }
}