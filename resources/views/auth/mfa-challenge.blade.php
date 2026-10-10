<x-layouts.guest title="Two-factor verification">
    <div class="mb-8"><h1 class="text-3xl font-semibold tracking-tight">Verify it’s you</h1><p class="mt-2 text-slate-500">Enter the six-digit code from your authenticator app, or one recovery code.</p></div>
    <form method="POST" action="{{ route('mfa.verify') }}" class="space-y-5">@csrf<x-input name="code" label="Authenticator or recovery code" autocomplete="one-time-code" required autofocus /><x-button type="submit" class="w-full">Verify and continue</x-button></form>
    <form method="POST" action="{{ route('mfa.cancel') }}" class="mt-4 text-center">@csrf @method('DELETE')<button class="text-sm text-slate-500 hover:text-slate-900 dark:hover:text-white">Cancel sign in</button></form>
</x-layouts.guest>
