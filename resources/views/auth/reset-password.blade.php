<x-layouts.guest title="Choose new password">
    <div class="mb-8"><h1 class="text-3xl font-semibold tracking-tight">Choose a new password</h1><p class="mt-2 text-slate-500">Use at least 12 characters that you do not reuse elsewhere.</p></div>
    <form method="POST" action="{{ route('password.store') }}" class="space-y-5">@csrf<input type="hidden" name="token" value="{{ $token }}"><x-input name="email" label="Email" type="email" :value="$email" required/><x-input name="password" label="New password" type="password" autocomplete="new-password" required/><x-input name="password_confirmation" label="Confirm password" type="password" autocomplete="new-password" required/><x-button type="submit" class="w-full">Reset password</x-button></form>
</x-layouts.guest>
