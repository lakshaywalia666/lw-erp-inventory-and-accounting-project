<x-layouts.app title="Confirm password" heading="Confirm password">
    <div class="mx-auto max-w-lg"><x-card title="Sensitive action" subtitle="Confirm your current password before continuing."><form method="POST" action="{{ route('password.confirm.store') }}" class="space-y-5">@csrf<x-input name="password" label="Current password" type="password" autocomplete="current-password" required autofocus/><x-button type="submit">Confirm password</x-button></form></x-card></div>
</x-layouts.app>
