<x-layouts.app :title="$role->exists ? 'Edit role' : 'New role'" :heading="$role->exists ? 'Edit role' : 'Create custom role'">
    <form method="POST" action="{{ $role->exists ? route('admin.roles.update', $role) : route('admin.roles.store') }}" class="max-w-5xl space-y-6">@csrf @if($role->exists)@method('PUT')@endif
        <x-card title="Role details"><x-input name="name" label="Role name" :value="$role->name" required/></x-card>
        <x-card title="Permissions" subtitle="Select only the access this role needs."><div class="grid gap-6 md:grid-cols-2 xl:grid-cols-3">@foreach($permissions as $group => $items)<fieldset><legend class="mb-3 text-sm font-semibold uppercase tracking-wide text-slate-500">{{ str($group)->headline() }}</legend><div class="space-y-2">@foreach($items as $permission)<label class="flex items-start gap-2 text-sm"><input type="checkbox" name="permissions[]" value="{{ $permission->name }}" class="mt-0.5 rounded" @checked(in_array($permission->name, old('permissions', $role->permissions?->pluck('name')->all() ?? [])))><span>{{ str($permission->name)->after('.')->replace('.', ' ')->headline() }}</span></label>@endforeach</div></fieldset>@endforeach</div></x-card>
        <div class="flex gap-3"><x-button type="submit">Save role</x-button><x-button variant="secondary" :href="route('admin.roles.index')">Cancel</x-button></div>
    </form>
</x-layouts.app>
