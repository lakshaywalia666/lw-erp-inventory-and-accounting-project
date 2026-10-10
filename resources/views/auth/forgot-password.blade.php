<x-layouts.guest title="Reset password">
    <div class="mb-8"><h1 class="text-3xl font-semibold tracking-tight">Reset your password</h1><p class="mt-2 text-slate-500">Enter your account email. For privacy, the response is the same whether or not it exists.</p></div>
    @if(session('status'))<div class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('status') }}</div>@endif
    <form method="POST" action="{{ route('password.email') }}" class="space-y-5">@csrf<x-input name="email" label="Email" type="email" autocomplete="email" required autofocus/><x-button type="submit" class="w-full">Send reset link</x-button></form>
    <a class="mt-5 block text-center text-sm text-slate-500" href="{{ route('login') }}">Back to sign in</a>
</x-layouts.guest>
