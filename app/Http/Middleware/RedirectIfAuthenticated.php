<?php

namespace App\Http\Middleware;

use App\Helpers\DeskReturn;
use Closure;
use Illuminate\Support\Facades\Auth;

class RedirectIfAuthenticated
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @param  string|null  $guard
     * @return mixed
     */
    public function handle($request, Closure $next, $guard = null)
    {
        if (Auth::guard($guard)->check()) {
            DeskReturn::remember($request);
            $desk = DeskReturn::intended($request);
            if ($desk && ! DeskReturn::pendingMfa(Auth::guard($guard)->user())) {
                return redirect()->away($desk);
            }

            return redirect()->route('dashboard.index');
        }

        return $next($request);
    }
}
