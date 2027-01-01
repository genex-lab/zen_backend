<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ExpireInactivePanelSession
{
    private const IDLE_MINUTES = 10;

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('registration.site.*')) {
            return $next($request);
        }

        $session = $request->session();
        $guard = Auth::guard('web');
        $lastActivity = $session->get('panel.last_activity');
        $expired = $lastActivity !== null && $lastActivity <= now()->subMinutes(self::IDLE_MINUTES)->timestamp;

        if ($guard->check() && ($expired || $guard->viaRemember())) {
            $guard->logoutCurrentDevice();
            $session->invalidate();
            $session->regenerateToken();
        }

        $response = $next($request);

        if ($guard->check()) {
            $session->put('panel.last_activity', now()->timestamp);
        }

        return $response;
    }
}
