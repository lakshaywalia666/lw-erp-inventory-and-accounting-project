<x-layouts.app title="Security" heading="Security & sessions" subheading="Protect your account and review access activity.">
    @if($canViewAdministration)<div class="mb-6 grid gap-4 sm:grid-cols-3"><x-card><p class="text-sm text-slate-500">Active accounts</p><p class="mt-2 text-3xl font-semibold">{{ $activeAccounts }}</p></x-card><x-card><p class="text-sm text-slate-500">Disabled accounts</p><p class="mt-2 text-3xl font-semibold">{{ $disabledAccounts }}</p></x-card><x-card><p class="text-sm text-slate-500">Failed logins · 24h</p><p class="mt-2 text-3xl font-semibold">{{ $failedLogins }}</p></x-card></div>@endif
    <div class="grid gap-6 xl:grid-cols-2">
        <x-card title="Two-factor authentication" subtitle="Use a time-based authenticator plus single-use recovery codes."><div class="flex items-center justify-between gap-4"><div><x-badge :tone="auth()->user()->two_factor_confirmed_at ? 'green' : 'amber'">{{ auth()->user()->two_factor_confirmed_at ? 'Enabled' : 'Not enabled' }}</x-badge><p class="mt-3 text-sm text-slate-500">Adds a verification step after your password.</p></div><x-button :href="route('security.mfa.setup')" variant="secondary">{{ auth()->user()->two_factor_confirmed_at ? 'Manage' : 'Set up' }}</x-button></div></x-card>
        <x-card title="Transaction PIN" subtitle="An optional hashed PIN for sensitive financial actions."><form method="POST" action="{{ route('security.pin.update') }}" class="space-y-4">@csrf @method('PUT')<x-input name="password" label="Current password" type="password" required/><div class="grid gap-4 sm:grid-cols-2"><x-input name="transaction_pin" label="New PIN" type="password" inputmode="numeric"/><x-input name="transaction_pin_confirmation" label="Confirm PIN" type="password" inputmode="numeric"/></div><x-button type="submit" variant="secondary">Update PIN</x-button></form></x-card>
    </div>
    <x-card class="mt-6" title="Your active sessions" subtitle="Revoke any browser or device you do not recognize."><div class="divide-y divide-slate-100 dark:divide-slate-800">@forelse($sessions as $session)<div class="flex flex-col gap-3 py-4 sm:flex-row sm:items-center sm:justify-between"><div><p class="text-sm font-medium">{{ str($session->user_agent)->limit(90) ?: 'Unknown browser' }}</p><p class="mt-1 text-xs text-slate-500">{{ $session->ip_address ?: 'Unknown IP' }} · {{ \Carbon\CarbonImmutable::createFromTimestamp($session->last_activity)->diffForHumans() }} @if(hash_equals(request()->session()->getId(), $session->id))· Current session @endif</p></div>@unless(hash_equals(request()->session()->getId(), $session->id))<form method="POST" action="{{ route('security.sessions.destroy', $session->id) }}">@csrf @method('DELETE')<x-button type="submit" variant="danger">Revoke</x-button></form>@endunless</div>@empty<p class="py-8 text-center text-sm text-slate-500">No database sessions were found.</p>@endforelse</div></x-card>
    @if(auth()->user()->isOwner())
        <x-card id="delete-owner-account" class="mt-6 scroll-mt-24" title="Delete your Owner account" subtitle="Only you can delete this Owner account. No administrator or other Owner can delete it.">
            @if($canDeleteOwnAccount)
                <form method="POST" action="{{ route('security.account.destroy') }}" class="space-y-4" onsubmit="return confirm('Delete your account permanently and sign out?')">
                    @csrf @method('DELETE')
                    <p class="text-sm text-red-600">Your business records will remain, but this account and all of its sessions will be disabled immediately.</p>
                    <x-input name="password" label="Current password" type="password" autocomplete="current-password" required/>
                    <x-input name="confirmation" label="Type DELETE MY ACCOUNT" placeholder="DELETE MY ACCOUNT" required/>
                    <x-button type="submit" variant="danger">Delete my account</x-button>
                </form>
            @else
                <div class="space-y-4">
                    <p class="rounded-xl bg-amber-50 p-4 text-sm text-amber-800 dark:bg-amber-950 dark:text-amber-200">This is the last active Owner account. Create another active Owner before deleting it so the business is not locked out.</p>
                    <x-button type="button" variant="danger" disabled>Delete my account</x-button>
                </div>
            @endif
        </x-card>
    @endif
    <x-card class="mt-6" title="Recent security activity"><div class="table-shell border-0 shadow-none"><table class="data-table"><thead><tr><th>Event</th><th>User</th><th>IP address</th><th>Time</th></tr></thead><tbody>@forelse($securityEvents as $event)<tr><td>{{ str($event->event)->replace('_',' ')->headline() }}</td><td>{{ $event->user?->name ?? 'Unknown' }}</td><td>{{ $event->ip_address ?? '—' }}</td><td>{{ $event->created_at->diffForHumans() }}</td></tr>@empty<tr><td colspan="4" class="text-center">No security events yet.</td></tr>@endforelse</tbody></table></div></x-card>
</x-layouts.app>
