<x-layouts.guest title="Sign in">
    <div class="mb-8"><h1 class="text-3xl font-semibold tracking-tight">Welcome back</h1><p class="mt-2 text-slate-500">Sign in with your username, email or phone.</p></div>
    <form method="POST" action="{{ route('login.store') }}" class="space-y-5">
        @csrf
        <x-input name="identity" label="Username, email or phone" autocomplete="username" required autofocus />
        <x-input name="password" label="Password" type="password" autocomplete="current-password" required />
        <div class="flex items-center justify-between gap-4"><label class="flex items-center gap-2 text-sm text-slate-600 dark:text-slate-300"><input type="checkbox" name="remember" value="1" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500"> Remember this device</label><a href="{{ route('password.request') }}" class="text-sm font-semibold" style="color:var(--accent)">Forgot password?</a></div>
        <x-button type="submit" class="w-full">Sign in securely</x-button>
    </form>
    <p class="mt-8 text-center text-xs text-slate-400">Protected private business system. Activity may be audited.</p>
</x-layouts.guest>
