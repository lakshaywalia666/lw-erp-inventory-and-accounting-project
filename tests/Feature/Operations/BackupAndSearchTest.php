<?php

namespace Tests\Feature\Operations;

use App\Models\Customer;
use App\Models\User;
use App\Services\Backup\BackupService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class BackupAndSearchTest extends TestCase
{
    use DatabaseMigrations;

    public function test_php_database_backup_restores_rows_and_verifies_checksum(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $customer = Customer::query()->create([
            'customer_code' => 'CUS-RESTORE', 'name' => 'Before backup', 'primary_phone' => '9876543210',
            'primary_phone_normalized' => '919876543210', 'status' => 'active', 'created_by' => $user->id,
        ]);
        $service = app(BackupService::class);
        $backup = $service->createDatabase($user->id);
        $customer->update(['name' => 'Changed after backup']);
        Customer::query()->create([
            'customer_code' => 'CUS-LATER', 'name' => 'Created later', 'primary_phone' => '9000000000',
            'primary_phone_normalized' => '919000000000', 'status' => 'active', 'created_by' => $user->id,
        ]);

        $service->restore($backup);

        $this->assertDatabaseHas('customers', ['customer_code' => 'CUS-RESTORE', 'name' => 'Before backup']);
        $this->assertDatabaseMissing('customers', ['customer_code' => 'CUS-LATER']);
        $this->assertDatabaseHas('backup_records', ['id' => $backup->id, 'sha256' => $backup->sha256]);
    }

    public function test_global_search_returns_only_authorized_result_categories(): void
    {
        $user = User::factory()->create();
        Permission::query()->create(['name' => 'customers.view', 'guard_name' => 'web']);
        $user->givePermissionTo('customers.view');
        Customer::query()->create([
            'customer_code' => 'CUS-SEARCH', 'name' => 'Searchable Person', 'primary_phone' => '9876543210',
            'primary_phone_normalized' => '919876543210', 'status' => 'active', 'created_by' => $user->id,
        ]);

        $this->actingAs($user)->getJson(route('global-search', ['q' => 'Searchable']))
            ->assertOk()->assertJsonPath('data.0.type', 'Customer')->assertJsonMissing(['type' => 'Account']);
    }
}
