<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Security\SecurityEventLogger;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use PragmaRX\Google2FA\Google2FA;

class SecurityController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $sessions = DB::table('sessions')->where('user_id', $user->id)->orderByDesc('last_activity')->get();
        $canViewAdministration = $user->can('security.view');

        return view('admin.security.index', [
            'sessions' => $sessions,
            'canViewAdministration' => $canViewAdministration,
            'securityEvents' => SecurityEvent::query()->with('user')
                ->unless($canViewAdministration, fn ($query) => $query->where('user_id', $user->id))
                ->latest('created_at')->limit(20)->get(),
            'failedLogins' => $canViewAdministration ? SecurityEvent::query()->where('event', 'login_failed')->where('created_at', '>=', now()->subDay())->count() : null,
            'disabledAccounts' => $canViewAdministration ? User::query()->where('status', 'disabled')->count() : null,
            'activeAccounts' => $canViewAdministration ? User::query()->where('status', 'active')->count() : null,
            'canDeleteOwnAccount' => $user->isOwner() && User::role('Owner')
                ->where('status', 'active')->whereKeyNot($user->id)->exists(),
            'criticalActions' => $canViewAdministration ? AuditLog::query()->whereIn('action', [
                'role.updated', 'settings.updated', 'user.deleted', 'user.self_deleted', 'backup.restored', 'period.reopened',
            ])->latest('created_at')->limit(10)->get() : collect(),
        ]);
    }

    public function mfaSetup(Request $request, Google2FA $totp): View
    {
        if ($request->user()->two_factor_confirmed_at) {
            return view('admin.security.mfa-disable');
        }

        $secret = $request->session()->get('mfa.setup_secret') ?: $totp->generateSecretKey(32);
        $request->session()->put('mfa.setup_secret', $secret);
        $label = $request->user()->email;
        $issuer = config('app.name');
        $uri = $totp->getQRCodeUrl($issuer, $label, $secret);
        $renderer = new ImageRenderer(new RendererStyle(240, 2), new SvgImageBackEnd);
        $svg = (new Writer($renderer))->writeString($uri);

        return view('admin.security.mfa-setup', [
            'secret' => $secret,
            'qrDataUri' => 'data:image/svg+xml;base64,'.base64_encode($svg),
        ]);
    }

    public function mfaConfirm(Request $request, Google2FA $totp, AuditLogger $audit, SecurityEventLogger $events): RedirectResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'current_password'],
            'code' => ['required', 'digits:6'],
        ]);
        $secret = $request->session()->get('mfa.setup_secret');

        if (! $secret || ! $totp->verifyKey($secret, $validated['code'], 1)) {
            throw ValidationException::withMessages(['code' => 'The authenticator code is not valid.']);
        }

        $plainCodes = collect(range(1, 8))->map(
            fn (): string => Str::lower(Str::random(8).'-'.Str::random(8)),
        )->all();
        $user = $request->user();
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => array_map(fn (string $code): string => Hash::make($code), $plainCodes),
            'two_factor_confirmed_at' => now(),
        ])->save();
        $request->session()->forget('mfa.setup_secret');
        $request->session()->put('mfa.new_recovery_codes', $plainCodes);
        $audit->log('user.mfa_enabled', $user);
        $events->log('mfa_enabled', $user, $user->email);

        return redirect()->route('security.recovery-codes');
    }

    public function recoveryCodes(Request $request): View|RedirectResponse
    {
        $codes = $request->session()->pull('mfa.new_recovery_codes');

        return $codes
            ? view('admin.security.recovery-codes', compact('codes'))
            : redirect()->route('security.index');
    }

    public function mfaDisable(Request $request, AuditLogger $audit, SecurityEventLogger $events): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password']]);
        $user = $request->user();
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();
        $audit->log('user.mfa_disabled', $user);
        $events->log('mfa_disabled', $user, $user->email);

        return redirect()->route('security.index')->with('status', 'Two-factor authentication disabled.');
    }

    public function updatePin(Request $request, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'current_password'],
            'transaction_pin' => ['nullable', 'confirmed', 'digits_between:4,8'],
        ]);
        $user = $request->user();
        $user->forceFill(['transaction_pin' => $validated['transaction_pin'] ?: null])->save();
        $audit->log($validated['transaction_pin'] ? 'user.transaction_pin_changed' : 'user.transaction_pin_removed', $user);

        return back()->with('status', $validated['transaction_pin'] ? 'Transaction PIN updated.' : 'Transaction PIN removed.');
    }

    public function revokeSession(Request $request, string $session): RedirectResponse
    {
        if (hash_equals($request->session()->getId(), $session)) {
            throw ValidationException::withMessages(['session' => 'Use Sign out to end the current session.']);
        }
        DB::table('sessions')->where('id', $session)->where('user_id', $request->user()->id)->delete();

        return back()->with('status', 'Session revoked.');
    }

    public function destroyAccount(Request $request, AuditLogger $audit): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isOwner(), 403);
        $request->validate([
            'password' => ['required', 'current_password'],
            'confirmation' => ['required', 'in:DELETE MY ACCOUNT'],
        ]);
        $otherActiveOwnerExists = User::role('Owner')
            ->where('status', 'active')->whereKeyNot($user->id)->exists();
        if (! $otherActiveOwnerExists) {
            throw ValidationException::withMessages([
                'account' => 'Create another active Owner before deleting this account.',
            ]);
        }

        DB::transaction(function () use ($user, $audit): void {
            $audit->log('user.self_deleted', $user, $user->toArray());
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $user->forceFill(['status' => 'disabled'])->save();
            $user->delete();
        });

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'Your Owner account was deleted.');
    }
}
