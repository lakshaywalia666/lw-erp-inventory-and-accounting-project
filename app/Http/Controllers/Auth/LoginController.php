<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Services\Security\SecurityEventLogger;
use App\Services\Settings\BusinessSettings;
use App\Services\Support\PhoneNormalizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(
        LoginRequest $request,
        PhoneNormalizer $phones,
        BusinessSettings $settings,
        SecurityEventLogger $events,
    ): RedirectResponse {
        $identity = $request->string('identity')->toString();
        $throttleKey = 'login:'.Str::lower($identity).'|'.$request->ip();
        $maxAttempts = (int) config('business.login.max_attempts_per_minute', 5);

        if (RateLimiter::tooManyAttempts($throttleKey, $maxAttempts)) {
            $events->log('login_rate_limited', identity: $identity, metadata: [
                'retry_after' => RateLimiter::availableIn($throttleKey),
            ]);

            return back()->withErrors(['identity' => 'Too many attempts. Try again shortly.'])->onlyInput('identity');
        }

        $normalizedPhone = $phones->normalize($identity, (string) $settings->get('default_country_code', '91'));
        $lowerIdentity = Str::lower($identity);
        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [$lowerIdentity])
            ->orWhereRaw('LOWER(username) = ?', [$lowerIdentity])
            ->when($normalizedPhone, fn ($query) => $query->orWhere('phone_normalized', $normalizedPhone))
            ->first();

        if (! $user || ! Hash::check($request->string('password')->toString(), $user->password)) {
            RateLimiter::hit($throttleKey, 60);
            $this->recordFailedAttempt($user, $identity, $events);

            return back()->withErrors(['identity' => 'The supplied credentials are not valid.'])->onlyInput('identity');
        }

        if ($user->status !== 'active' || ($user->locked_until && $user->locked_until->isFuture())) {
            RateLimiter::hit($throttleKey, 60);
            $events->log('login_blocked', $user, $identity, ['status' => $user->status]);

            return back()->withErrors(['identity' => 'This account is not available. Contact the business owner.'])->onlyInput('identity');
        }

        RateLimiter::clear($throttleKey);
        $user->forceFill(['failed_login_attempts' => 0, 'locked_until' => null])->save();

        if (Hash::needsRehash($user->password)) {
            $user->forceFill(['password' => $request->string('password')->toString()])->save();
        }

        if ($user->two_factor_confirmed_at && $user->two_factor_secret) {
            $request->session()->put([
                'login.pending_user_id' => $user->id,
                'login.remember' => $request->boolean('remember'),
            ]);
            $request->session()->regenerate();

            return redirect()->route('mfa.challenge');
        }

        return $this->completeLogin($request, $user, $request->boolean('remember'), $events);
    }

    public function destroy(Request $request, SecurityEventLogger $events): RedirectResponse
    {
        $user = $request->user();
        $events->log('logout', $user, $user?->email);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function completeLogin(Request $request, User $user, bool $remember, SecurityEventLogger $events): RedirectResponse
    {
        Auth::login($user, $remember);
        $request->session()->regenerate();
        $request->session()->forget(['login.pending_user_id', 'login.remember']);
        $user->forceFill([
            'failed_login_attempts' => 0,
            'locked_until' => null,
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();
        $events->log('login_success', $user, $user->email);

        return redirect()->intended(route('dashboard'));
    }

    private function recordFailedAttempt(?User $user, string $identity, SecurityEventLogger $events): void
    {
        $events->log('login_failed', $user, $identity);

        if (! $user) {
            return;
        }

        $attempts = $user->failed_login_attempts + 1;
        $lockedUntil = $attempts >= (int) config('business.login.account_lock_attempts', 8)
            ? now()->addMinutes((int) config('business.login.account_lock_minutes', 15))
            : null;
        $user->forceFill(['failed_login_attempts' => $attempts, 'locked_until' => $lockedUntil])->save();

        if ($lockedUntil) {
            $events->log('account_temporarily_locked', $user, $identity, ['locked_until' => $lockedUntil->toIso8601String()]);
        }
    }
}
