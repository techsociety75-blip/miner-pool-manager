<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    /** Step 1: email + password. If 2FA is on, the user is NOT logged in yet. */
    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $credentials['email'])->first();

        // Always run one bcrypt check, even for unknown emails, so the response
        // time does not reveal which emails are registered (timing side channel).
        $hash = $user?->password ?? self::dummyHash();
        $passwordOk = Hash::check($credentials['password'], $hash);

        if (! $user || ! $passwordOk) {
            throw ValidationException::withMessages(['email' => 'These credentials do not match our records.']);
        }

        if ($user->hasTwoFactorEnabled()) {
            $request->session()->regenerate();
            $request->session()->put('login.id', $user->id);
            $request->session()->put('login.remember', $request->boolean('remember'));
            $request->session()->put('login.expires', now()->addMinutes(5)->timestamp);

            return redirect()->route('two-factor.challenge');
        }

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return redirect()->intended(route('miners.index'));
    }

    public function challenge(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('login.id')) {
            return redirect()->route('login');
        }

        return view('auth.two-factor-challenge');
    }

    /** Step 2: the 6-digit code from the authenticator app. */
    public function verifyChallenge(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string']]);

        $userId = $request->session()->get('login.id');
        $expires = $request->session()->get('login.expires', 0);

        if (! $userId || now()->timestamp > $expires) {
            $request->session()->forget(['login.id', 'login.remember', 'login.expires']);

            return redirect()->route('login')->withErrors(['email' => 'Your login expired, please sign in again.']);
        }

        $user = User::findOrFail($userId);
        $step = $user->hasTwoFactorEnabled()
            ? Totp::verify($user->two_factor_secret, $request->input('code'))
            : null;

        // Claim the time-step in ONE atomic UPDATE: a wrong code, a re-used code,
        // or the slower of two parallel requests with the same code all get 0 rows.
        $claimed = $step !== null && User::whereKey($user->id)
            ->where(fn ($q) => $q->whereNull('two_factor_last_step')->orWhere('two_factor_last_step', '<', $step))
            ->update(['two_factor_last_step' => $step]) === 1;

        if (! $claimed) {
            throw ValidationException::withMessages(['code' => 'The code is invalid.']);
        }

        $remember = (bool) $request->session()->pull('login.remember', false);
        $request->session()->forget(['login.id', 'login.expires']);

        Auth::login($user, $remember);
        $request->session()->regenerate();

        return redirect()->intended(route('miners.index'));
    }

    /**
     * Hashed once and cached, so unknown emails cost exactly one bcrypt check –
     * the same as known ones (a Hash::make per request would make them slower).
     */
    private static function dummyHash(): string
    {
        return Cache::rememberForever('auth.dummy-hash', fn () => Hash::make(Str::random(40)));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
