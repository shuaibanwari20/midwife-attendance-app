<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class AdminAuthController extends Controller
{
    public function showLogin(): View
    {
        return view('admin.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'ایمیل را وارد کنید.',
            'email.email' => 'ایمیل نامعتبر است.',
            'password.required' => 'رمز عبور را وارد کنید.',
        ]);

        // Feature 21 — login lockout: after 5 failed attempts the account
        // locks for 15 minutes (per email + IP), per the hardening standard.
        $lockKey = 'admin-login|' . strtolower($credentials['email']) . '|' . $request->ip();
        if (RateLimiter::tooManyAttempts($lockKey, 5)) {
            $minutes = (int) ceil(RateLimiter::availableIn($lockKey) / 60);

            return back()->withErrors([
                'email' => "به دلیل تلاش‌های ناموفق زیاد، ورود موقتاً قفل شد. {$minutes} دقیقه بعد دوباره تلاش کنید.",
            ])->onlyInput('email');
        }

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            $request->session()->regenerate();

            if (! Auth::user()->is_admin) {
                Auth::logout();
                RateLimiter::hit($lockKey, 15 * 60);

                return back()->withErrors(['email' => 'شما دسترسی مدیریت ندارید.']);
            }

            RateLimiter::clear($lockKey);

            return redirect()->intended(route('admin.dashboard'));
        }

        RateLimiter::hit($lockKey, 15 * 60);

        return back()->withErrors(['email' => 'ایمیل یا رمز عبور نادرست است.'])->onlyInput('email');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}
