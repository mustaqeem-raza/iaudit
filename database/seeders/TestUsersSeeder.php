<?php

namespace Database\Seeders;

use App\Models\AuditTrailIaudit;
use App\Models\User;
use App\Models\UserRoleIaudit;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class TestUsersSeeder extends Seeder
{
    public function run(): void
    {
        if ($this->command === null) {
            throw new RuntimeException('Run this seeder through Artisan so it can prompt for the test password.');
        }

        $target = $this->guardDatabaseTarget();

        if ($target === 'staging') {
            $connection = config('database.default');
            $host = config("database.connections.{$connection}.host");
            $database = config("database.connections.{$connection}.database");

            if (! $this->command->confirm(
                "Write the test users to {$database} on {$host} for https://"
                    . config('database-management.test_access.staging_host') . '?',
                false
            )) {
                throw new RuntimeException('Staging test-user seeding was not confirmed. No users were changed.');
            }
        }

        $password = $this->command->secret('Enter the shared password for these test users (type test12345)');
        if (! is_string($password) || $password === '') {
            throw new RuntimeException('A password is required for the test users.');
        }

        DB::transaction(function () use ($password): void {
            $legacyAdmin = User::where('email', 'test@example.com')->lockForUpdate()->first();
            $adminEmail = config('database-management.test_access.administrator_email');
            $admin = User::where('email', $adminEmail)->lockForUpdate()->first();

            if ($legacyAdmin !== null && $admin !== null && $legacyAdmin->id !== $admin->id) {
                throw new RuntimeException(
                    'Both test@example.com and iaudit.administrator@example.com exist; refusing to merge or overwrite accounts.'
                );
            }

            $administrator = $this->saveTestUser(
                $admin ?? $legacyAdmin ?? new User(),
                $adminEmail,
                'Test',
                'Administrator',
                $password
            );

            $director = $this->saveTestUser(
                User::where('email', 'iaudit.director@example.com')->lockForUpdate()->first() ?? new User(),
                'iaudit.director@example.com',
                'Test',
                'Director',
                $password
            );

            $consultant = $this->saveTestUser(
                User::where('email', 'iaudit.consultant@example.com')->lockForUpdate()->first() ?? new User(),
                'iaudit.consultant@example.com',
                'Test',
                'Consultant',
                $password
            );

            $this->syncTestRole($administrator, 'administrator');
            $this->syncTestRole($director, 'director');
            $this->syncTestRole($consultant, 'consultant');
        });

        $this->command?->info('Test users and their iAudit roles are ready.');
    }

    private function guardDatabaseTarget(): string
    {
        $connection = config('database.default');
        $host = config("database.connections.{$connection}.host");
        $appUrl = parse_url((string) config('app.url'));
        $appUrlHost = strtolower($appUrl['host'] ?? '');
        $appUrlScheme = strtolower($appUrl['scheme'] ?? '');

        if ($connection !== 'mysql') {
            throw new RuntimeException('TestUsersSeeder requires the MySQL connection. No users were changed.');
        }

        if (app()->environment('local')
            && in_array($host, ['127.0.0.1', 'localhost', '::1'], true)
            && in_array($appUrlHost, ['127.0.0.1', 'localhost', '::1'], true)) {
            return 'local';
        }

        if ($appUrlScheme === 'https' && $appUrlHost === config('database-management.test_access.staging_host')) {
            return 'staging';
        }

        throw new RuntimeException(
            'TestUsersSeeder only permits a loopback local setup or the explicitly confirmed iAudit staging URL. No users were changed.'
        );
    }

    private function saveTestUser(
        User $user,
        string $email,
        string $firstName,
        string $lastName,
        string $password
    ): User {
        if ($user->exists && $user->getAttribute('deleted_at') !== null) {
            throw new RuntimeException("Refusing to reactivate deleted test account {$email}.");
        }

        $attributes = [
            'first_name' => $firstName,
            'last_name'  => $lastName,
            'email'      => $email,
            'password'   => $password,
        ];

        if (! $user->exists) {
            $attributes['uuid'] = (string) Str::uuid();
        }

        $user->forceFill($attributes)->save();

        return $user;
    }

    private function syncTestRole(User $user, string $role): void
    {
        $row = UserRoleIaudit::where('user_id', $user->id)->lockForUpdate()->first();
        $previousRole = $row?->role;
        $roles = config('database-management.roles');

        if ($previousRole === $role) {
            return;
        }

        if ($row === null) {
            UserRoleIaudit::create(['user_id' => $user->id, 'role' => $role]);
        } else {
            $row->update(['role' => $role]);
        }

        AuditTrailIaudit::create([
            'user_id' => null,
            'action'  => 'role',
            'record'  => $user->email,
            'detail'  => 'Test role assigned by TestUsersSeeder.',
            'changes' => [[
                'label'  => 'Role',
                'before' => $previousRole === null ? '—' : ($roles[$previousRole] ?? '—'),
                'after'  => $roles[$role],
            ]],
        ]);
    }
}
