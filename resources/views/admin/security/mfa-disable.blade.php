<x-layouts.app title="Manage 2FA" heading="Two-factor authentication">
    <div class="max-w-xl"><x-card title="Two-factor authentication is enabled" subtitle="Disabling it removes the authenticator secret and every recovery code."><form method="POST" action="{{ route('security.mfa.disable') }}" class="space-y-4">@csrf @method('DELETE')<x-input name="password" label="Current password" type="password" required/><x-button type="submit" variant="danger">Disable two-factor authentication</x-button></form></x-card></div>
</x-layouts.app>
