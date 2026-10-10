<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>{{ $title ?? __('Sign in') }} · {{ $business['application_name'] }}</title>
    @if(!empty($business['favicon_path']))
        <link rel="icon" href="{{ asset('storage/'.$business['favicon_path']) }}">
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen" style="--accent: {{ $business['theme_accent'] }}">
    <main class="grid min-h-screen lg:grid-cols-2">
        <section class="hidden bg-slate-950 p-12 text-white lg:flex lg:flex-col lg:justify-between">
            <div class="flex items-center gap-3">
                @if(!empty($business['logo_path']))
                    <img src="{{ asset('storage/'.$business['logo_path']) }}" alt="" class="h-11 w-11 rounded-xl object-contain bg-white p-1">
                @else
                    <div class="grid h-11 w-11 place-items-center rounded-xl text-lg font-bold text-white" style="background: var(--accent)">{{ str($business['application_name'])->substr(0, 1)->upper() }}</div>
                @endif
                <div><p class="font-semibold">{{ $business['application_name'] }}</p><p class="text-sm text-slate-400">{{ $business['business_name'] }}</p></div>
            </div>
            <div class="max-w-lg">
                <p class="text-4xl font-semibold leading-tight">Your business, accounted for clearly.</p>
                <p class="mt-4 text-lg leading-relaxed text-slate-400">Private billing, inventory, ledgers and reporting for your team.</p>
            </div>
            <p class="text-xs text-slate-500">Private internal system · Authorized staff only</p>
        </section>
        <section class="flex items-center justify-center p-6 sm:p-10">
            <div class="w-full max-w-md">
                <div class="mb-8 flex items-center gap-3 lg:hidden">
                    <div class="grid h-10 w-10 place-items-center rounded-xl font-bold text-white" style="background: var(--accent)">{{ str($business['application_name'])->substr(0, 1)->upper() }}</div>
                    <p class="font-semibold">{{ $business['application_name'] }}</p>
                </div>
                {{ $slot }}
            </div>
        </section>
    </main>
</body>
</html>
