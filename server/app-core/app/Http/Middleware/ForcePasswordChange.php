<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Removed at his order (2026-12-02): the forced password-change gate
 * bothered the admin («این مزاحم نشوه»), so this middleware is now a
 * pass-through. The must_change_password column/flag still exists but
 * nothing enforces it; changing the password stays voluntary in
 * Settings. Kept as a class so bootstrap/app.php wiring stays valid.
 */
class ForcePasswordChange
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }
}
