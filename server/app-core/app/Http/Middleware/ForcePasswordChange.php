<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Item 1 hardening (his order 2026-11-30): while the admin account still
 * uses the seeded default password, the panel is locked to the Settings
 * page — the admin must set their own password before anything else in
 * the panel opens. The flag is set by the seeder/migration and cleared
 * by SettingsController when the password actually changes.
 */
class ForcePasswordChange
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (
            $user &&
            $user->must_change_password &&
            ! $request->routeIs('admin.settings*') &&
            ! $request->routeIs('admin.logout')
        ) {
            return redirect()
                ->route('admin.settings')
                ->with('ok', 'برای امنیت پنل، اول رمز عبور پیش‌فرض را به رمز خودتان تغییر دهید — در کارت «حساب مدیر» رمز فعلی را وارد کنید و رمز جدید بنویسید.');
        }

        return $next($request);
    }
}
