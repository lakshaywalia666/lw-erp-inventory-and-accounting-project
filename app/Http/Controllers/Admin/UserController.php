<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Settings\BusinessSettings;
use App\Services\Support\PhoneNormalizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search'));
        $users = User::query()->with('roles')
            ->when($search, fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            }))
            ->latest()->paginate(20)->withQueryString();

        return view('admin.users.index', compact('users', 'search'));
    }

    public function create(): View
    {
        abort_unless(request()->user()->can('users.create'), 403);

        return view('admin.users.form', [
            'targetUser' => new User(['status' => 'active']),
            'roles' => Role::query()->orderBy('name')->get(),
        ]);
    }

    public function store(
        StoreUserRequest $request,
        PhoneNormalizer $phones,
        BusinessSettings $settings,
        AuditLogger $audit,
    ): RedirectResponse {
        $data = $request->validated();
        $normalized = $phones->normalize($data['phone'] ?? null, (string) $settings->get('default_country_code', '91'));
        if ($normalized && User::query()->where('phone_normalized', $normalized)->exists()) {
            throw ValidationException::withMessages(['phone' => 'That phone number is already used by another user.']);
        }

        $user = DB::transaction(function () use ($data, $normalized, $request): User {
            $user = User::query()->create([
                ...Arr::except($data, ['role', 'password_confirmation']),
                'phone_normalized' => $normalized,
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);
            $user->syncRoles([$data['role']]);

            return $user;
        });
        $audit->log('user.created', $user, new: Arr::except($user->toArray(), ['password']));

        return redirect()->route('admin.users.index')->with('status', 'Staff account created.');
    }

    public function edit(User $user): View
    {
        abort_unless(request()->user()->can('users.edit'), 403);
        abort_if($user->isOwner() && ! request()->user()->is($user), 403);

        return view('admin.users.form', [
            'targetUser' => $user->load('roles'),
            'roles' => Role::query()->orderBy('name')->get(),
        ]);
    }

    public function update(
        UpdateUserRequest $request,
        User $user,
        PhoneNormalizer $phones,
        BusinessSettings $settings,
        AuditLogger $audit,
    ): RedirectResponse {
        abort_if($user->isOwner() && ! $request->user()->is($user), 403);
        $data = $request->validated();
        $normalized = $phones->normalize($data['phone'] ?? null, (string) $settings->get('default_country_code', '91'));
        if ($normalized && User::query()->where('phone_normalized', $normalized)->whereKeyNot($user->id)->exists()) {
            throw ValidationException::withMessages(['phone' => 'That phone number is already used by another user.']);
        }

        $old = $user->toArray();
        DB::transaction(function () use ($data, $normalized, $user, $request): void {
            $attributes = Arr::except($data, ['role', 'password_confirmation']);
            if (blank($attributes['password'] ?? null)) {
                unset($attributes['password']);
            } else {
                $attributes['password_changed_at'] = now();
            }
            $user->fill([
                ...$attributes,
                'phone_normalized' => $normalized,
                'updated_by' => $request->user()->id,
            ])->save();
            $user->syncRoles([$data['role']]);
            DB::table('sessions')->where('user_id', $user->id)->delete();
        });
        $audit->log('user.updated', $user, $old, $user->fresh()->toArray());

        return redirect()->route('admin.users.index')->with('status', 'Staff account updated.');
    }

    public function destroy(Request $request, User $user, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('users.disable'), 403);
        if ($user->isOwner()) {
            throw ValidationException::withMessages(['user' => 'Owner accounts cannot be deleted.']);
        }
        if ($request->user()->is($user)) {
            throw ValidationException::withMessages(['user' => 'You cannot delete your own account.']);
        }

        $audit->log('user.deleted', $user, $user->toArray());
        DB::transaction(function () use ($user): void {
            $user->forceFill(['status' => 'disabled'])->save();
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $user->delete();
        });

        return redirect()->route('admin.users.index')->with('status', 'Staff account removed and signed out.');
    }

    public function revokeSessions(Request $request, User $user, AuditLogger $audit): RedirectResponse
    {
        abort_unless($request->user()->can('users.sessions'), 403);
        DB::table('sessions')->where('user_id', $user->id)->delete();
        $audit->log('user.sessions_revoked', $user);

        return back()->with('status', 'All sessions for '.$user->name.' were revoked.');
    }
}
