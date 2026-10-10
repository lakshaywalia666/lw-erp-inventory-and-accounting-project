<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Security\SecurityEventLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;
use PragmaRX\Google2FA\Google2FA;

class MfaChallengeController extends Controller
{
    public function create(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('login.pending_user_id')) {
            return redirect()->route('login');
        }

        return view('auth.mfa-challenge');
    }

    public function store(Request $request, Google2FA $totp, SecurityEventLogger $events, LoginController $login): RedirectResponse
    {
        $validated = $request->validate(['code' => ['required', 'string', 'max:64']]);
        $user = User::query()->find($request->session()->get('login.pending_user_id'));

        if (! $user || ! $user->isActive() || ! $user->two_factor_secret) {
            $request->session()->forget(['login.pending_user_id', 'login.remember']);

            return redirect()->route('login')->withErrors(['identity' => 'Please sign in again.']);
        }

        $code = preg_replace('/\s+/', '', $validated['code']);
        $validTotp = ctype_digit($code) && $totp->verifyKey($user->two_factor_secret, $code, 1);
        $validRecovery = false;
        $remainingCodes = $user->two_factor_recovery_codes ?? [];

        if (! $validTotp) {
            foreach ($remainingCodes as $index => $hash) {
                if (Hash::check($code, $hash)) {
                    unset($remainingCodes[$index]);
                    $validRecovery = true;
                    break;
                }
            }
        }

        if (! $validTotp && ! $validRecovery) {
            $events->log('mfa_challenge_failed', $user, $user->email);

            return back()->withErrors(['code' => 'That authenticator or recovery code is not valid.']);
        }

        if ($validRecovery) {
            $user->forceFill(['two_factor_recovery_codes' => array_values($remainingCodes)])->save();
        }
        $events->log('mfa_challenge_passed', $user, $user->email, ['recovery_code' => $validRecovery]);

        return $login->completeLogin($request, $user, (bool) $request->session()->get('login.remember'), $events);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->session()->forget(['login.pending_user_id', 'login.remember']);
        $request->session()->regenerate();

        return redirect()->route('login');
    }
}
