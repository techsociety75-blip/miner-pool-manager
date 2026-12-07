<?php

namespace App\Http\Controllers;

use App\Support\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Enable flow: generate secret -> user scans it -> user proves it works with a
 * code -> only then is 2FA switched on. Disabling needs the password again.
 */
class TwoFactorController extends Controller
{
    public function show(Request $request): View
    {
        $user = $request->user();

        return view('profile.two-factor', [
            'user' => $user,
            'secret' => $user->two_factor_confirmed_at ? null : $user->two_factor_secret,
            'uri' => $user->two_factor_secret && ! $user->two_factor_confirmed_at
                ? Totp::provisioningUri($user->two_factor_secret, $user->email, config('app.name'))
                : null,
        ]);
    }

    public function enable(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);

        $request->user()->forceFill([
            'two_factor_secret' => Totp::generateSecret(),
            'two_factor_confirmed_at' => null,
            'two_factor_last_step' => null,
        ])->save();

        return redirect()->route('two-factor.show');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string']]);
        $user = $request->user();

        if (! $user->two_factor_secret) {
            return redirect()->route('two-factor.show');
        }

        $step = Totp::verify($user->two_factor_secret, $request->input('code'));
        if ($step === null) {
            throw ValidationException::withMessages(['code' => 'The code is invalid.']);
        }

        $user->forceFill([
            'two_factor_confirmed_at' => now(),
            'two_factor_last_step' => $step,
        ])->save();

        return redirect()->route('two-factor.show')->with('status', 'Two-factor authentication is on.');
    }

    public function disable(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);

        $request->user()->forceFill([
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_step' => null,
        ])->save();

        return redirect()->route('two-factor.show')->with('status', 'Two-factor authentication is off.');
    }
}
