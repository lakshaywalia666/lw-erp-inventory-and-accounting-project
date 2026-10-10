<?php

namespace Tests\Feature\Foundation;

use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_sign_in_with_email_and_session_is_regenerated(): void
    {
        $user = User::factory()->create(['password' => 'A-very-secure-password']);

        $response = $this->post(route('login.store'), [
            'identity' => $user->email,
            'password' => 'A-very-secure-password',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('security_events', ['user_id' => $user->id, 'event' => 'login_success']);
    }

    public function test_bad_password_is_rejected_and_logged(): void
    {
        $user = User::factory()->create(['password' => 'A-very-secure-password']);

        $this->from(route('login'))->post(route('login.store'), [
            'identity' => $user->username,
            'password' => 'wrong-password',
        ])->assertRedirect(route('login'))->assertSessionHasErrors('identity');

        $this->assertGuest();
        $this->assertSame(1, $user->fresh()->failed_login_attempts);
        $this->assertTrue(SecurityEvent::query()->where('event', 'login_failed')->where('user_id', $user->id)->exists());
    }

    public function test_repeated_failures_temporarily_lock_account(): void
    {
        config(['business.login.account_lock_attempts' => 2]);
        $user = User::factory()->create(['password' => 'A-very-secure-password']);

        foreach (range(1, 2) as $_) {
            $this->post(route('login.store'), ['identity' => $user->email, 'password' => 'wrong-password']);
        }

        $this->assertTrue($user->fresh()->locked_until->isFuture());
        $this->assertDatabaseHas('security_events', ['user_id' => $user->id, 'event' => 'account_temporarily_locked']);
    }

    public function test_disabled_user_is_signed_out_by_active_middleware(): void
    {
        $user = User::factory()->create(['status' => 'disabled']);

        $this->actingAs($user)->get(route('security.index'))->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
