<?php

namespace Tests\Feature\Foundation;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_cannot_open_owner_settings(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('admin.settings.edit'))->assertForbidden();
    }

    public function test_owner_role_bypasses_permission_checks(): void
    {
        Role::query()->create(['name' => 'Owner', 'guard_name' => 'web']);
        $owner = User::factory()->create();
        $owner->assignRole('Owner');

        $this->actingAs($owner)->get(route('admin.settings.edit'))->assertOk()->assertSee('Business settings');
    }

    public function test_owner_account_cannot_be_deleted_by_another_owner(): void
    {
        Role::query()->create(['name' => 'Owner', 'guard_name' => 'web']);
        $actingOwner = User::factory()->create();
        $targetOwner = User::factory()->create();
        $actingOwner->assignRole('Owner');
        $targetOwner->assignRole('Owner');

        $this->actingAs($actingOwner)->delete(route('admin.users.destroy', $targetOwner))->assertSessionHasErrors('user');
        $this->assertDatabaseHas('users', ['id' => $targetOwner->id, 'deleted_at' => null]);
    }

    public function test_owner_can_delete_only_their_own_account_when_another_owner_exists(): void
    {
        Role::query()->create(['name' => 'Owner', 'guard_name' => 'web']);
        $owner = User::factory()->create(['password' => 'password']);
        $remainingOwner = User::factory()->create();
        $owner->assignRole('Owner');
        $remainingOwner->assignRole('Owner');

        $this->actingAs($owner)->delete(route('security.account.destroy'), [
            'password' => 'password',
            'confirmation' => 'DELETE MY ACCOUNT',
        ])->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertSoftDeleted('users', ['id' => $owner->id, 'status' => 'disabled']);
        $this->assertDatabaseHas('users', ['id' => $remainingOwner->id, 'status' => 'active', 'deleted_at' => null]);
    }

    public function test_last_active_owner_cannot_delete_their_account(): void
    {
        Role::query()->create(['name' => 'Owner', 'guard_name' => 'web']);
        $owner = User::factory()->create(['password' => 'password']);
        $owner->assignRole('Owner');

        $this->actingAs($owner)->from(route('security.index'))->delete(route('security.account.destroy'), [
            'password' => 'password',
            'confirmation' => 'DELETE MY ACCOUNT',
        ])->assertRedirect(route('security.index'))->assertSessionHasErrors('account');

        $this->assertDatabaseHas('users', ['id' => $owner->id, 'status' => 'active', 'deleted_at' => null]);
    }

    public function test_owner_navigation_links_directly_to_their_delete_account_section(): void
    {
        Role::query()->create(['name' => 'Owner', 'guard_name' => 'web']);
        $owner = User::factory()->create();
        $owner->assignRole('Owner');

        $this->actingAs($owner)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Delete My Account')
            ->assertSee(route('security.index').'#delete-owner-account', false);
        $this->actingAs($owner)->get(route('security.index'))
            ->assertOk()
            ->assertSee('Delete my account')
            ->assertSee('This is the last active Owner account');
    }
}
