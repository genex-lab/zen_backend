<?php

namespace App\Http\Middleware;

use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;

class AuthenticatePanel extends Authenticate
{
    protected function authenticate($request, array $guards): void
    {
        $panel = Filament::getCurrentOrDefaultPanel();
        if ($request->routeIs($panel->generateRouteName('auth.logout')) && $panel->auth()->check()) {
            $this->auth->shouldUse($panel->getAuthGuard());

            return;
        }

        parent::authenticate($request, $guards);
    }
}
