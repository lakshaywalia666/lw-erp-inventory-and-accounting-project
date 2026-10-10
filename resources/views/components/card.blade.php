@props(['title' => null, 'subtitle' => null])
<section {{ $attributes->class('surface') }}>
    @if($title || $subtitle)<header class="border-b border-slate-100 px-4 py-3 dark:border-slate-800 sm:px-5 sm:py-4"><h2 class="font-semibold">{{ $title }}</h2>@if($subtitle)<p class="mt-1 text-sm text-slate-500">{{ $subtitle }}</p>@endif</header>@endif
    <div class="p-4 sm:p-5">{{ $slot }}</div>
</section>
