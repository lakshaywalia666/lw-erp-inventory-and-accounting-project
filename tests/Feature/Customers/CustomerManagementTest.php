<?php

namespace Tests\Feature\Customers;

use App\Models\Account;
use App\Models\Customer;
use App\Models\FinancialYear;
use App\Models\JournalEntry;
use App\Models\Tag;
use App\Models\User;
use Database\Seeders\AccountingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class CustomerManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_is_created_with_normalized_phone_permanent_code_and_addresses(): void
    {
        $user = $this->userWith(['customers.view', 'customers.create']);

        $this->actingAs($user)->post(route('customers.store'), $this->validCustomer([
            'primary_phone' => '98765 43210',
            'billing_line_1' => '12 Market Road',
            'billing_city' => 'Delhi',
            'shipping_same' => '1',
            'tags' => 'priority, wholesale',
        ]))->assertRedirect();

        $customer = Customer::query()->firstOrFail();
        $this->assertSame('919876543210', $customer->primary_phone_normalized);
        $this->assertSame('CUS-000001', $customer->customer_code);
        $this->assertSame(26, strlen($customer->ulid));
        $this->assertCount(2, $customer->addresses);
        $this->assertSame('12 Market Road', $customer->shippingAddress()?->line_1);
        $this->assertEqualsCanonicalizing(['priority', 'wholesale'], $customer->tags->pluck('name')->all());
    }

    public function test_possible_duplicate_is_rejected_without_authorized_override(): void
    {
        $user = $this->userWith(['customers.view', 'customers.create']);
        $this->customer($user, ['name' => 'Reet Passi', 'primary_phone_normalized' => '919876543210']);

        $this->actingAs($user)->from(route('customers.create'))->post(route('customers.store'), $this->validCustomer([
            'name' => 'Reet P.',
            'primary_phone' => '9876543210',
            'duplicate_override' => '1',
        ]))->assertRedirect(route('customers.create'))->assertSessionHasErrors('duplicate_override');

        $this->assertSame(1, Customer::query()->count());
    }

    public function test_phone_can_change_without_changing_customer_identity(): void
    {
        $user = $this->userWith(['customers.view', 'customers.edit']);
        $customer = $this->customer($user);
        $ulid = $customer->ulid;
        $code = $customer->customer_code;

        $this->actingAs($user)->put(route('customers.update', $customer), $this->validCustomer([
            'primary_phone' => '9988776655',
        ]))->assertRedirect(route('customers.show', $customer));

        $customer->refresh();
        $this->assertSame($ulid, $customer->ulid);
        $this->assertSame($code, $customer->customer_code);
        $this->assertSame('919988776655', $customer->primary_phone_normalized);
    }

    public function test_phone_lookup_finds_customer_from_human_format(): void
    {
        $user = $this->userWith(['customers.view']);
        $customer = $this->customer($user, ['primary_phone_normalized' => '919876543210']);

        $this->actingAs($user)->getJson(route('customers.lookup', ['phone' => '9876543210']))
            ->assertOk()->assertJsonPath('data.ulid', $customer->ulid);
    }

    public function test_customer_profile_shows_full_statement_with_separate_outstanding_and_advance(): void
    {
        $user = $this->userWith(['customers.view']);
        $customer = $this->customer($user);
        $year = FinancialYear::query()->create([
            'name' => 'FY 2026-27', 'starts_on' => '2026-04-01', 'ends_on' => '2027-03-31',
            'is_current' => true, 'status' => 'open',
        ]);
        $this->seed(AccountingSeeder::class);

        $sale = JournalEntry::query()->create([
            'entry_number' => 'JV-TEST-001', 'entry_date' => '2026-08-30',
            'financial_year_id' => $year->id, 'posting_type' => 'primary',
            'description' => 'Test customer bill', 'status' => 'posted', 'created_by' => $user->id,
        ]);
        $sale->lines()->createMany([
            ['account_id' => Account::query()->where('system_role', 'accounts_receivable')->value('id'), 'customer_id' => $customer->id, 'debit' => 200, 'credit' => 0],
            ['account_id' => Account::query()->where('system_role', 'sales')->value('id'), 'debit' => 0, 'credit' => 200],
        ]);
        $receipt = JournalEntry::query()->create([
            'entry_number' => 'JV-TEST-002', 'entry_date' => '2026-08-31',
            'financial_year_id' => $year->id, 'posting_type' => 'primary',
            'description' => 'Test money received', 'status' => 'posted', 'created_by' => $user->id,
        ]);
        $receipt->lines()->createMany([
            ['account_id' => Account::query()->where('system_role', 'cash')->value('id'), 'debit' => 50, 'credit' => 0],
            ['account_id' => Account::query()->where('system_role', 'accounts_receivable')->value('id'), 'customer_id' => $customer->id, 'debit' => 0, 'credit' => 50],
        ]);

        $this->actingAs($user)->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSeeText('Customer statement')
            ->assertSeeText('Bill amount (+)')
            ->assertSeeText('Payment / return (-)')
            ->assertSeeText('Outstanding')
            ->assertSeeText('₹150.00');
    }

    public function test_customer_merge_preserves_children_and_records_audit(): void
    {
        $user = $this->userWith(['customers.view', 'customers.merge']);
        $source = $this->customer($user, ['customer_code' => 'CUS-SOURCE', 'name' => 'Duplicate Customer']);
        $target = $this->customer($user, ['customer_code' => 'CUS-TARGET', 'name' => 'Canonical Customer', 'primary_phone' => '9999999999', 'primary_phone_normalized' => '919999999999']);
        $source->addresses()->create(['type' => 'billing', 'line_1' => 'Old address', 'country' => 'India']);
        $source->notesHistory()->create(['note' => 'Important history', 'created_by' => $user->id]);
        $tag = Tag::query()->create(['name' => 'legacy']);
        $source->tags()->attach($tag);

        $this->actingAs($user)->post(route('customers.merge', $source), [
            'target_customer' => $target->ulid,
            'reason' => 'Confirmed duplicate after speaking with customer',
            'password' => 'password',
        ])->assertRedirect(route('customers.show', $target));

        $this->assertSame($target->id, $source->fresh()->merged_into_id);
        $this->assertDatabaseHas('customer_notes', ['customer_id' => $target->id, 'note' => 'Important history']);
        $this->assertDatabaseHas('customer_tag', ['customer_id' => $target->id, 'tag_id' => $tag->id]);
        $this->assertDatabaseHas('customer_merges', ['source_customer_id' => $source->id, 'target_customer_id' => $target->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'customer.merged', 'auditable_id' => $target->id]);
    }

    private function validCustomer(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Reet Passi',
            'primary_phone' => '9876543210',
            'opening_balance' => '0',
            'opening_balance_type' => 'debit',
            'status' => 'active',
            'billing_country' => 'India',
            'shipping_country' => 'India',
        ], $overrides);
    }

    private function userWith(array $permissions): User
    {
        $user = User::factory()->create();
        foreach ($permissions as $name) {
            Permission::query()->firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        $user->givePermissionTo($permissions);

        return $user;
    }

    private function customer(User $user, array $overrides = []): Customer
    {
        return Customer::query()->create(array_replace([
            'customer_code' => 'CUS-TEST-'.str()->random(6),
            'name' => 'Reet Passi',
            'primary_phone' => '9876543210',
            'primary_phone_normalized' => '919876543210',
            'opening_balance' => 0,
            'opening_balance_type' => 'debit',
            'status' => 'active',
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ], $overrides));
    }
}
