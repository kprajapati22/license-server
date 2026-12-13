<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLog;
use App\Services\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The signed-in admin's two-factor sign-in: turn on (scan, confirm with a
 * code), new recovery codes, turn off. Turning off or making new codes
 * needs the password; lost phone and codes: php artisan admin:2fa-reset.
 */
class AccountController extends Controller
{
    public function __construct(private TwoFactor $twoFactor, private AuditLog $audit) {}

    public function show(Request $request): View
    {
        $user = $request->user();
        $secret = $user->hasTwoFactor() ? null : $request->session()->get('admin.2fa_setup');

        return view('admin.account.show', [
            'user' => $user,
            'setupSecret' => $secret,
            'qr' => $secret ? $this->twoFactor->qrSvg($user->email, $secret) : null,
            'recoveryCodes' => $request->session()->get('recovery_codes'),
            'recoveryLeft' => count($user->two_factor_recovery_codes ?? []),
        ]);
    }

    /** Step 1: a new secret, kept in the session until a code confirms it. */
    public function start(Request $request): RedirectResponse
    {
        abort_if($request->user()->hasTwoFactor(), 409);
        $request->session()->put('admin.2fa_setup', $this->twoFactor->newSecret());

        return redirect()->route('admin.account');
    }

    /** Step 2: the first code from the app proves it was set up right. */
    public function confirm(Request $request): RedirectResponse
    {
        $user = $request->user();
        $secret = $request->session()->get('admin.2fa_setup');
        abort_if($user->hasTwoFactor() || ! is_string($secret), 409);

        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        if (! $this->twoFactor->verify($user, $data['code'], $secret)) {
            throw ValidationException::withMessages(['code' => 'That code is not right. Check the time on your phone and try the next code.']);
        }

        $codes = $this->twoFactor->newRecoveryCodes();
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => $codes,
            'two_factor_confirmed_at' => now(),
        ])->save();
        $request->session()->forget('admin.2fa_setup');
        $this->audit->record('2fa.enabled', $user->email);

        return redirect()->route('admin.account')
            ->with('recovery_codes', $codes)
            ->with('status', 'Two-factor sign-in is on. Save the recovery codes below now: they are shown only once.');
    }

    public function cancel(Request $request): RedirectResponse
    {
        $request->session()->forget('admin.2fa_setup');

        return redirect()->route('admin.account');
    }

    public function recoveryCodes(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasTwoFactor(), 409);
        $this->checkPassword($request);

        $codes = $this->twoFactor->newRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => $codes])->save();
        $this->audit->record('2fa.recovery_codes', $user->email);

        return redirect()->route('admin.account')
            ->with('recovery_codes', $codes)
            ->with('status', 'New recovery codes made; the old ones no longer work. Save these now.');
    }

    public function disable(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->hasTwoFactor(), 409);
        $this->checkPassword($request);

        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
        $this->audit->record('2fa.disabled', $user->email);

        return redirect()->route('admin.account')->with('status', 'Two-factor sign-in is off.');
    }

    private function checkPassword(Request $request): void
    {
        $request->validate(['password' => ['required', 'string', 'max:255']]);
        if (! Hash::check($request->input('password'), $request->user()->password)) {
            throw ValidationException::withMessages(['password' => 'That is not your password.']);
        }
    }
}
