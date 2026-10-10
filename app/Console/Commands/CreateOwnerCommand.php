<?php

namespace App\Console\Commands;

use App\Models\FinancialYear;
use App\Models\User;
use App\Services\Settings\BusinessSettings;
use App\Services\Support\PhoneNormalizer;
use Carbon\CarbonImmutable;
use Database\Seeders\AccountingSeeder;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateOwnerCommand extends Command
{
    protected $signature = 'app:create-owner
                            {--skip-if-exists : Exit successfully when an Owner account already exists}';

    protected $description = 'Create the protected first Owner account';

    public function handle(PhoneNormalizer $phones, BusinessSettings $settings): int
    {
        $this->call('db:seed', ['--class' => RolePermissionSeeder::class, '--force' => true]);
        $this->call('db:seed', ['--class' => CatalogSeeder::class, '--force' => true]);
        $this->call('db:seed', ['--class' => AccountingSeeder::class, '--force' => true]);

        if (User::role('Owner')->exists()) {
            if ($this->option('skip-if-exists')) {
                $this->info('An Owner account already exists; keeping the existing account.');

                return self::SUCCESS;
            }

            $this->error('An Owner account already exists. Use the user administration screen to manage it.');

            return self::FAILURE;
        }

        $name = trim((string) $this->ask('Owner name'));
        $email = Str::lower(trim((string) $this->ask('Owner email')));
        $phone = trim((string) $this->ask('Owner phone'));
        $suggestedUsername = Str::slug(Str::before($email, '@'), '_') ?: 'owner';
        $username = Str::lower(trim((string) $this->ask('Username', $suggestedUsername)));
        $password = (string) $this->secret('Password (minimum 12 characters)');
        $confirmation = (string) $this->secret('Confirm password');

        $errors = [];
        if ($name === '' || mb_strlen($name) > 150) {
            $errors[] = 'Name is required and must be at most 150 characters.';
        }
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Enter a valid email address.';
        }
        if (! preg_match('/^[a-z0-9_-]{3,80}$/', $username)) {
            $errors[] = 'Username must be 3-80 letters, numbers, underscores or dashes.';
        }
        if (mb_strlen($password) < 12) {
            $errors[] = 'Password must contain at least 12 characters.';
        }
        if (! hash_equals($password, $confirmation)) {
            $errors[] = 'Password confirmation does not match.';
        }
        if (User::query()->where('email', $email)->orWhere('username', $username)->exists()) {
            $errors[] = 'The email or username is already in use.';
        }
        if ($errors) {
            foreach ($errors as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        DB::transaction(function () use ($name, $email, $phone, $username, $password, $phones, $settings): void {
            $owner = User::query()->create([
                'name' => $name,
                'email' => $email,
                'username' => $username,
                'phone' => $phone,
                'phone_normalized' => $phones->normalize($phone, (string) $settings->get('default_country_code', '91')),
                'password' => $password,
                'status' => 'active',
                'email_verified_at' => now(),
                'password_changed_at' => now(),
            ]);
            $owner->assignRole('Owner');
            $this->createCurrentFinancialYear($settings);
        });

        $this->info('Owner account created successfully. The password was not logged or displayed.');

        return self::SUCCESS;
    }

    private function createCurrentFinancialYear(BusinessSettings $settings): void
    {
        if (FinancialYear::query()->exists()) {
            return;
        }
        $month = (int) $settings->get('financial_year_start_month', 4);
        $today = CarbonImmutable::today();
        $start = $today->month >= $month
            ? $today->startOfYear()->month($month)->startOfMonth()
            : $today->subYear()->startOfYear()->month($month)->startOfMonth();
        $end = $start->addYear()->subDay();
        FinancialYear::query()->create([
            'name' => $start->format('Y').'-'.$end->format('y'),
            'starts_on' => $start,
            'ends_on' => $end,
            'is_current' => true,
            'status' => 'open',
        ]);
    }
}
