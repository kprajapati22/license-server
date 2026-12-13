<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLog;
use App\Services\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Sign-in for the web panel. Admins are created with php artisan admin:create.
 * With two-factor sign-in on, the password only leads to the code step
 * (/admin/two-factor); the admin is signed in after the code.
 */
class AuthController extends Controller
{
    public const MAX_ATTEMPTS = 5;

    /** Minutes the code step stays open after the password. */
    public const CHALLENGE_MINUTES = 5;

    public function __construct(private AuditLog $audit) {}

    public function show(): View|RedirectResponse
    {
        return Auth::check() ? redirect()->route('admin.dashboard') : view('admin.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        // Per email + IP, so one attacker cannot lock out the real admin from elsewhere.
        $key = 'admin-login:'.Str::lower($data['email']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages([
                'email' => 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.',
            ]);
        }

        $provider = Auth::getProvider();
        $user = $provider->retrieveByCredentials(['email' => $data['email']]);
        if (! $user instanceof User || ! $provider->validateCredentials($user, ['password' => $data['password']])) {
            RateLimiter::hit($key, 60);
            $this->audit->record('login.failed', Str::lower($data['email']), [], 'Not signed in');

            throw ValidationException::withMessages(['email' => 'These details do not match an admin.']);
        }

        RateLimiter::clear($key);

        if ($user->hasTwoFactor()) {
            $request->session()->put('admin.2fa', [
                'id' => $user->id,
                'remember' => $request->boolean('remember'),
                'until' => now()->addMinutes(self::CHALLENGE_MINUTES)->timestamp,
            ]);

            return redirect()->route('admin.two-factor');
        }

        return $this->signIn($request, $user, $request->boolean('remember'), 'password');
    }

    public function challenge(Request $request): View|RedirectResponse
    {
        return $this->pendingUser($request) ? view('admin.two-factor') : redirect()->route('admin.login');
    }

    public function verify(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $user = $this->pendingUser($request);
        if ($user === null) {
            return redirect()->route('admin.login')->withErrors(['email' => 'Sign in again: the code step expired.']);
        }

        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:20'],
            'recovery_code' => ['nullable', 'string', 'max:40'],
        ]);

        $key = 'admin-2fa:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages(['code' => 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.']);
        }

        $method = null;
        if (filled($data['code'] ?? null) && $twoFactor->verify($user, $data['code'])) {
            $method = 'authenticator app';
        } elseif (filled($data['recovery_code'] ?? null) && $twoFactor->useRecoveryCode($user, $data['recovery_code'])) {
            $method = 'recovery code';
        }

        if ($method === null) {
            RateLimiter::hit($key, 60);
            $this->audit->record('login.2fa_failed', $user->email, [], 'Not signed in');

            throw ValidationException::withMessages(['code' => 'That code is not right. Codes change every 30 seconds.']);
        }

        RateLimiter::clear($key);
        $remember = (bool) $request->session()->pull('admin.2fa.remember', false);
        $request->session()->forget('admin.2fa');

        return $this->signIn($request, $user, $remember, $method);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }

    private function signIn(Request $request, User $user, bool $remember, string $method): RedirectResponse
    {
        Auth::login($user, $remember);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        $this->audit->record('login', $user->email, ['with' => $method]);

        if ($method === 'recovery code') {
            $left = count($user->two_factor_recovery_codes ?? []);

            return redirect()->route('admin.account')->with('status', "Signed in with a recovery code. {$left} left: make new ones if you are running low.");
        }

        return redirect()->intended(route('admin.dashboard'));
    }

    /** The admin who passed the password step and still has to give a code. */
    private function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get('admin.2fa');
        if (! is_array($pending) || ($pending['until'] ?? 0) < now()->timestamp) {
            $request->session()->forget('admin.2fa');

            return null;
        }

        $user = User::find($pending['id'] ?? 0);

        return $user?->hasTwoFactor() ? $user : null;
    }
}
