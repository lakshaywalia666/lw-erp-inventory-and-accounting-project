<x-layouts.app title="Recovery codes" heading="Save your recovery codes">
    <div class="max-w-2xl"><x-card title="Shown once" subtitle="Store these codes in a secure password manager. Each code works only once."><div class="grid grid-cols-2 gap-2 rounded-xl bg-slate-100 p-5 font-mono text-sm dark:bg-slate-800">@foreach($codes as $code)<code>{{ $code }}</code>@endforeach</div><x-button class="mt-5" :href="route('security.index')">I saved these codes</x-button></x-card></div>
</x-layouts.app>
