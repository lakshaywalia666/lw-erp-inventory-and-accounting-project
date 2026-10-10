<?php

namespace Tests\Feature\Foundation;

use App\Models\FinancialYear;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OwnerCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_first_owner_can_be_created_interactively(): void
    {
        $this->artisan('app:create-owner')
            ->expectsQuestion('Owner name', 'Business Owner')
            ->expectsQuestion('Owner email', 'owner@example.com')
            ->expectsQuestion('Owner phone', '9876543210')
            ->expectsQuestion('Username', 'owner')
            ->expectsQuestion('Password (minimum 12 characters)', 'A-strong-owner-password')
            ->expectsQuestion('Confirm password', 'A-strong-owner-password')
            ->expectsOutputToContain('Owner account created successfully')
            ->assertSuccessful();

        $owner = User::query()->where('email', 'owner@example.com')->firstOrFail();
        $this->assertTrue($owner->hasRole('Owner'));
        $this->assertSame('919876543210', $owner->phone_normalized);
        $this->assertTrue(FinancialYear::query()->where('is_current', true)->exists());
    }
}
