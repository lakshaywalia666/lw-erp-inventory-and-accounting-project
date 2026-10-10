<x-layouts.app title="Staff" heading="Staff accounts" subheading="Create staff, assign roles and control access.">
    <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <form class="flex max-w-md flex-1 gap-2"><x-input name="search" :value="$search" placeholder="Search staff…" class="min-w-0"/><x-button type="submit" variant="secondary">Search</x-button></form>
        @can('users.create')<x-button :href="route('admin.users.create')">+ Add staff</x-button>@endcan
    </div>
    @if($users->count())
        <div class="table-shell"><table class="data-table"><thead><tr><th>Staff member</th><th>Role</th><th>Status</th><th>Last login</th><th class="text-right">Actions</th></tr></thead><tbody>
        @foreach($users as $user)<tr><td><div class="font-medium text-slate-900 dark:text-white">{{ $user->name }}</div><div class="text-xs text-slate-500">{{ $user->username }} · {{ $user->email }}</div></td><td>{{ $user->roles->pluck('name')->join(', ') ?: 'No role' }}</td><td><x-badge :tone="$user->status === 'active' ? 'green' : 'red'">{{ ucfirst($user->status) }}</x-badge></td><td>{{ $user->last_login_at?->diffForHumans() ?? 'Never' }}</td><td><div class="flex justify-end gap-2">@if(! $user->isOwner() || auth()->user()->is($user))@can('users.edit')<x-button variant="ghost" :href="route('admin.users.edit', $user)">Edit</x-button>@endcan @endif @can('users.sessions')<form method="POST" action="{{ route('admin.users.sessions.destroy', $user) }}">@csrf @method('DELETE')<x-button variant="secondary" type="submit">Sign out</x-button></form>@endcan</div></td></tr>@endforeach
        </tbody></table></div><div class="mt-5">{{ $users->links() }}</div>
    @else<x-empty-state title="No staff found" message="Create the first staff account or change the search filter." action="Add staff" :href="auth()->user()->can('users.create') ? route('admin.users.create') : null"/>@endif
</x-layouts.app>
