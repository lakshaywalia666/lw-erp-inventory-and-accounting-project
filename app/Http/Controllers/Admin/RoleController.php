<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    public function index(): View
    {
        return view('admin.roles.index', [
            'roles' => Role::query()->withCount(['users', 'permissions'])->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        abort_unless(request()->user()->can('roles.create'), 403);

        return $this->form(new Role(['guard_name' => 'web']));
    }

    public function store(Request $request, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('roles.create'), 403);
        $validated = $this->validateRole($request);
        $role = Role::query()->create(['name' => $validated['name'], 'guard_name' => 'web']);
        $role->syncPermissions($validated['permissions'] ?? []);
        $audit->log('role.created', $role, new: ['name' => $role->name, 'permissions' => $validated['permissions'] ?? []]);

        return redirect()->route('admin.roles.index')->with('status', 'Role created.');
    }

    public function edit(Role $role): View
    {
        abort_unless(request()->user()->can('roles.edit'), 403);

        return $this->form($role->load('permissions'));
    }

    public function update(Request $request, Role $role, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('roles.edit'), 403);
        if ($role->name === 'Owner') {
            throw ValidationException::withMessages(['name' => 'The protected Owner role cannot be edited.']);
        }
        $old = ['name' => $role->name, 'permissions' => $role->permissions->pluck('name')->all()];
        $validated = $this->validateRole($request, $role);
        $role->update(['name' => $validated['name']]);
        $role->syncPermissions($validated['permissions'] ?? []);
        $audit->log('role.updated', $role, $old, ['name' => $role->name, 'permissions' => $validated['permissions'] ?? []]);

        return redirect()->route('admin.roles.index')->with('status', 'Role updated.');
    }

    public function destroy(Request $request, Role $role, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('roles.delete'), 403);
        if (in_array($role->name, ['Owner', 'Administrator', 'Accountant', 'Billing Staff', 'Inventory Manager', 'Viewer'], true)) {
            throw ValidationException::withMessages(['role' => 'Default roles cannot be deleted.']);
        }
        if ($role->users()->exists()) {
            throw ValidationException::withMessages(['role' => 'Reassign users before deleting this role.']);
        }
        $audit->log('role.deleted', $role, ['name' => $role->name]);
        $role->delete();

        return back()->with('status', 'Role deleted.');
    }

    private function form(Role $role): View
    {
        return view('admin.roles.form', [
            'role' => $role,
            'permissions' => Permission::query()->orderBy('name')->get()->groupBy(fn ($permission) => str($permission->name)->before('.')->toString()),
        ]);
    }

    private function validateRole(Request $request, ?Role $role = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('roles', 'name')->ignore($role?->id)],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', 'exists:permissions,name'],
        ]);
    }
}
