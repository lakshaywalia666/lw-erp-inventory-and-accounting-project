<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex,nofollow">
    <meta name="theme-color" content="{{ $business['theme_accent'] }}">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <title>{{ $title ?? __('Dashboard') }} · {{ $business['application_name'] }}</title>
    @if(!empty($business['favicon_path']))<link rel="icon" href="{{ asset('storage/'.$business['favicon_path']) }}">@endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
@php($paletteCommands=collect([
    auth()->user()->can('customers.create')?['key'=>'customer','type'=>'Command','title'=>'Add customer','subtitle'=>'Create a customer record','url'=>route('customers.create')]:null,
    auth()->user()->can('products.create')?['key'=>'product','type'=>'Command','title'=>'Add product','subtitle'=>'Create a sale or stock item','url'=>route('products.create')]:null,
    auth()->user()->can('quotations.create')?['key'=>'quotation','type'=>'Command','title'=>'Create quotation','subtitle'=>'Prepare a customer quote','url'=>route('quotations.create')]:null,
    auth()->user()->can('invoices.create')?['key'=>'invoice','type'=>'Command','title'=>'Make bill','subtitle'=>'Keyboard: Alt+I','url'=>route('invoices.create')]:null,
    auth()->user()->can('purchases.create')?['key'=>'purchase','type'=>'Command','title'=>'Record purchase','subtitle'=>'Receive supplier stock','url'=>route('purchases.create')]:null,
    auth()->user()->can('expenses.create')?['key'=>'expense','type'=>'Command','title'=>'Record expense','subtitle'=>'Post a business expense','url'=>route('expenses.create')]:null,
    auth()->user()->can('payments.create')?['key'=>'payment','type'=>'Command','title'=>'Receive payment','subtitle'=>'Keyboard: Alt+P','url'=>route('payments.create')]:null,
])->filter()->values())
<body x-data="shell" class="min-h-screen" style="--accent: {{ $business['theme_accent'] }}">
    <div class="min-h-screen lg:flex">
        <div x-cloak x-show="mobileMenuOpen" x-transition.opacity class="fixed inset-0 z-40 bg-slate-950/50 lg:hidden" @click="mobileMenuOpen=false"></div>
        <aside :class="mobileMenuOpen ? 'translate-x-0' : '-translate-x-full'" class="fixed inset-y-0 left-0 z-50 flex w-[min(18rem,calc(100vw-2rem))] flex-col border-r border-slate-200 bg-white transition-transform duration-200 dark:border-slate-800 dark:bg-slate-900 lg:sticky lg:top-0 lg:h-screen lg:w-72 lg:translate-x-0">
            <div class="flex h-20 items-center justify-between px-5">
                <a href="{{ route('dashboard') }}" class="flex min-w-0 items-center gap-3">
                    @if(!empty($business['logo_path']))
                        <img src="{{ asset('storage/'.$business['logo_path']) }}" alt="" class="h-10 w-10 rounded-xl object-contain">
                    @else
                        <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl font-bold text-white" style="background: var(--accent)">{{ str($business['application_name'])->substr(0, 1)->upper() }}</span>
                    @endif
                    <span class="truncate font-semibold">{{ $business['application_name'] }}</span>
                </a>
                <button class="rounded-lg p-2 lg:hidden" @click="mobileMenuOpen=false" aria-label="Close menu">✕</button>
            </div>
            <nav class="flex-1 space-y-1 overflow-y-auto px-4 pb-5" aria-label="Main navigation">
                @can('dashboard.view')<a class="nav-link {{ request()->routeIs('dashboard') ? 'nav-link-active' : '' }}" href="{{ route('dashboard') }}"><span>⌂</span> Dashboard</a>@endcan
                @if(Route::has('customers.index')) @can('customers.view')<a class="nav-link {{ request()->routeIs('customers.*') ? 'nav-link-active' : '' }}" href="{{ route('customers.index') }}"><span>◎</span> Customers</a>@endcan @endif
                @can('suppliers.view')<a class="nav-link {{ request()->routeIs('suppliers.*') ? 'nav-link-active' : '' }}" href="{{ route('suppliers.index') }}"><span>◇</span> Suppliers</a>@endcan
                @if(Route::has('products.index')) @can('products.view')<a class="nav-link {{ request()->routeIs('products.*') ? 'nav-link-active' : '' }}" href="{{ route('products.index') }}"><span>□</span> Products</a>@endcan @endif
                @can('products.view')<a class="nav-link {{ request()->routeIs('catalog.*') ? 'nav-link-active' : '' }}" href="{{ route('catalog.index') }}"><span>▦</span> Catalog</a>@endcan
                @can('inventory.view')<a class="nav-link {{ request()->routeIs('inventory.*') ? 'nav-link-active' : '' }}" href="{{ route('inventory.index') }}"><span>▥</span> Inventory</a>@endcan
                @can('quotations.view')<a class="nav-link {{ request()->routeIs('quotations.*') ? 'nav-link-active' : '' }}" href="{{ route('quotations.index') }}"><span>▧</span> Quotations</a>@endcan
                @if(Route::has('invoices.index')) @can('invoices.view')<a class="nav-link {{ request()->routeIs('invoices.*') ? 'nav-link-active' : '' }}" href="{{ route('invoices.index') }}"><span>▤</span> Sales</a>@endcan @endif
                @can('purchases.view')<a class="nav-link {{ request()->routeIs('purchases.*') ? 'nav-link-active' : '' }}" href="{{ route('purchases.index') }}"><span>◫</span> Purchases</a>@endcan
                @can('expenses.view')<a class="nav-link {{ request()->routeIs('expenses.*') ? 'nav-link-active' : '' }}" href="{{ route('expenses.index') }}"><span>◩</span> Expenses</a>@endcan
                @if(Route::has('payments.index')) @can('payments.view')<a class="nav-link {{ request()->routeIs('payments.*') ? 'nav-link-active' : '' }}" href="{{ route('payments.index') }}"><span>₹</span> Payments</a>@endcan @endif
                @if(Route::has('accounting.index')) @can('accounting.view')<a class="nav-link {{ request()->routeIs('accounting.*') ? 'nav-link-active' : '' }}" href="{{ route('accounting.index') }}"><span>≋</span> Accounting</a>@endcan @endif
                @can('reports.view')<a class="nav-link {{ request()->routeIs('reports.*') ? 'nav-link-active' : '' }}" href="{{ route('reports.index') }}"><span>▤</span> Reports</a>@endcan
                @if(auth()->user()->canAny(['users.view','roles.view','settings.view','audit.view']))
                    <p class="px-3 pb-1 pt-5 text-xs font-semibold uppercase tracking-wider text-slate-400">Administration</p>
                    @can('users.view')<a class="nav-link {{ request()->routeIs('admin.users.*') ? 'nav-link-active' : '' }}" href="{{ route('admin.users.index') }}"><span>♙</span> Staff</a>@endcan
                    @can('roles.view')<a class="nav-link {{ request()->routeIs('admin.roles.*') ? 'nav-link-active' : '' }}" href="{{ route('admin.roles.index') }}"><span>⌘</span> Roles</a>@endcan
                    @if(auth()->user()->isOwner())<a class="nav-link {{ request()->routeIs('security.*') ? 'nav-link-active' : '' }} text-red-600 dark:text-red-400" href="{{ route('security.index') }}#delete-owner-account"><span>⊘</span> Delete My Account</a>@endif
                    @can('audit.view')<a class="nav-link {{ request()->routeIs('admin.audit.*') ? 'nav-link-active' : '' }}" href="{{ route('admin.audit.index') }}"><span>◷</span> Audit log</a>@endcan
                    @can('settings.view')<a class="nav-link {{ request()->routeIs('admin.settings.*') ? 'nav-link-active' : '' }}" href="{{ route('admin.settings.edit') }}"><span>⚙</span> Settings</a>@endcan
                    @can('health.view')<a class="nav-link {{ request()->routeIs('admin.health') ? 'nav-link-active' : '' }}" href="{{ route('admin.health') }}"><span>✚</span> System health</a>@endcan
                    @if(Route::has('admin.backups.index')) @can('backup.view')<a class="nav-link {{ request()->routeIs('admin.backups.*') ? 'nav-link-active' : '' }}" href="{{ route('admin.backups.index') }}"><span>⬡</span> Backups</a>@endcan @endif
                @endif
            </nav>
            <div class="border-t border-slate-200 p-4 dark:border-slate-800">
                <a href="{{ route('security.index') }}" class="nav-link"><span class="grid h-8 w-8 place-items-center rounded-full bg-slate-200 text-xs font-bold dark:bg-slate-700">{{ str(auth()->user()->name)->substr(0, 2)->upper() }}</span><span class="min-w-0"><span class="block truncate">{{ auth()->user()->name }}</span><span class="block truncate text-xs font-normal text-slate-400">{{ auth()->user()->roles->pluck('name')->join(', ') }}</span></span></a>
            </div>
        </aside>

        <div class="min-w-0 flex-1">
            <header class="sticky top-0 z-30 flex h-16 items-center justify-between gap-2 border-b border-slate-200 bg-white/90 px-2 backdrop-blur dark:border-slate-800 dark:bg-slate-950/90 sm:h-20 sm:px-6 lg:px-8">
                <div class="flex min-w-0 items-center gap-2 sm:gap-3"><button class="tap-target rounded-xl border border-slate-200 p-2.5 dark:border-slate-700 lg:hidden" @click="mobileMenuOpen=true" aria-label="Open menu">☰</button>@unless(request()->routeIs('dashboard'))<button id="page-back-button" type="button" data-fallback-url="{{ route('dashboard') }}" class="tap-target inline-flex items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-100 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800" aria-label="Go back"><span aria-hidden="true">←</span><span class="hidden sm:inline">Back</span></button>@endunless<div class="min-w-0"><h1 class="max-w-20 truncate text-sm font-semibold sm:max-w-none sm:text-lg">{{ $heading ?? $title ?? __('Dashboard') }}</h1>@isset($subheading)<p class="hidden truncate text-sm text-slate-500 md:block">{{ $subheading }}</p>@endisset</div></div>
                <div class="flex shrink-0 items-center gap-1 sm:gap-2">
                    <button id="global-search-trigger" type="button" aria-controls="global-search-overlay" aria-expanded="false" class="tap-target flex items-center gap-3 rounded-xl border border-slate-200 px-3 py-2 text-sm text-slate-500 dark:border-slate-700"><span class="hidden md:inline">Search anything…</span><span class="md:hidden">⌕</span><kbd class="hidden rounded bg-slate-100 px-1.5 py-0.5 text-xs dark:bg-slate-800 md:inline">Ctrl K</kbd></button>
                    <button @click="toggleTheme" class="tap-target rounded-xl border border-slate-200 p-2.5 text-sm dark:border-slate-700" aria-label="Toggle dark mode"><span x-text="dark ? '☀' : '☾'"></span></button>
                    <div class="relative" @click.outside="userMenuOpen=false">
                        <button @click="userMenuOpen=!userMenuOpen" class="tap-target rounded-xl border border-slate-200 px-3 py-2 text-sm font-medium dark:border-slate-700" aria-label="Open account menu"><span class="sm:hidden">{{ str(auth()->user()->name)->substr(0, 2)->upper() }}</span><span class="hidden sm:inline">{{ str(auth()->user()->name)->before(' ') }} ▾</span></button>
                        <div x-cloak x-show="userMenuOpen" x-transition class="absolute right-0 mt-2 w-52 rounded-xl border border-slate-200 bg-white p-2 shadow-xl dark:border-slate-700 dark:bg-slate-900">
                            <a class="nav-link" href="{{ route('security.index') }}">Security & sessions</a>
                            <a class="nav-link" href="{{ route('password.edit') }}">Change password</a>
                            <form method="POST" action="{{ route('logout') }}">@csrf<button class="nav-link w-full text-left text-red-600" type="submit">Sign out</button></form>
                        </div>
                    </div>
                </div>
            </header>
            <main class="min-w-0 overflow-x-hidden p-3 sm:p-6 lg:p-8">
                @if(session('status'))<div class="mb-5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-300">{{ session('status') }}</div>@endif
                @if($errors->any())<div class="mb-5 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-300"><p class="font-semibold">Please correct the following:</p><ul class="mt-1 list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
                {{ $slot }}
            </main>
        </div>
    </div>
    <div id="global-search-overlay" data-search-url="{{ route('global-search') }}" aria-hidden="true" hidden class="fixed inset-0 z-[100] flex items-start justify-center bg-slate-950/60 p-2 pt-[5vh] sm:p-4 sm:pt-[10vh]">
        <section class="w-full max-w-2xl overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-900" role="dialog" aria-modal="true" aria-label="Global search">
            <div class="flex items-center gap-3 border-b border-slate-200 p-4 dark:border-slate-800"><span>⌕</span><input id="global-search-input" class="w-full border-0 bg-transparent p-0 text-base focus:ring-0" placeholder="Search customers, phones, bills, products, barcodes or amounts…"><span id="global-search-loading" class="hidden text-xs text-slate-400">Searching…</span><button id="global-search-close" type="button" class="rounded-lg p-2 text-sm" aria-label="Close global search">Esc</button></div>
            <div class="max-h-[60vh] overflow-y-auto p-2"><div id="global-search-results"></div><p id="global-search-error" class="hidden p-8 text-center text-sm text-red-600 dark:text-red-400"></p><p id="global-search-empty" class="hidden p-8 text-center text-sm text-slate-500">No permitted records match your search.</p><p id="global-search-commands-label" class="px-3 py-2 text-xs uppercase tracking-wide text-slate-400">Quick commands</p></div>
        </section>
    </div>
    <script id="global-search-commands" type="application/json">@json($paletteCommands)</script>
</body>
</html>
