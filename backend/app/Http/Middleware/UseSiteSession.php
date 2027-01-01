<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class UseSiteSession
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->routeIs('registration.site.*')) {
            return $next($request);
        }

        $session = session()->driver();
        $name = $session->getName();
        $session->setName($name.'_site');

        try {
            return $next($request);
        } finally {
            $session->setName($name);
        }
    }
}
