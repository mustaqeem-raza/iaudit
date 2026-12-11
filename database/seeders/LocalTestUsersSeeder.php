<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class LocalTestUsersSeeder extends Seeder
{
    public function run(): void
    {
        $this->guardLocalDatabase();

        if ($this->command === null) {
            throw new RuntimeException('Run this seeder through Artisan so it can prompt for the test password.');
        }

        $password = $this->command->secret('Enter the shared password for these local test users (type test12345)');
        if (! is_string($password) || $password === '') {
            throw new RuntimeException('A password is required for the local test users.');
        }

        DB::transaction(function () use ($password): void {
            $legacyAdmin = User::where('email', 'test@example.com')->lockForUpdate()->first();
            $admin = User::where('email', 'iaudit.administrator@example.com')->lockForUpdate()->first();

            if ($legacyAdmin !== null && $admin !== null && $legacyAdmin->id !== $admin->id) {
                throw new RuntimeException(
                    'Both test@example.com and iaudit.administrator@example.com exist; refusing to merge or overwrite accounts.'
                );
            }

            $this->saveTestUser(
                $admin ?? $legacyAdmin ?? new User(),
                'iaudit.administrator@example.com',
                'Test',
                'Administrator',
                $password
            );

            $this->saveTestUser(
                User::where('email', 'iaudit.director@example.com')->lockForUpdate()->first() ?? new User(),
                'iaudit.director@example.com',
                'Test',
                'Director',
                $password
            );

            $this->saveTestUser(
                User::where('email', 'iaudit.consultant@example.com')->lockForUpdate()->first() ?? new User(),
                'iaudit.consultant@example.com',
                'Test',
                'Consultant',
                $password
            );
        });

        $this->command?->info('Local iAudit test users are ready. Assign Nutrastat and iAudit roles through their respective systems.');
    }

    private function guardLocalDatabase(): void
    {
        $host = config('database.connections.mysql.host');

        if (! app()->environment('local')
            || config('database.default') !== 'mysql'
            || ! in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) {
            throw new RuntimeException(
                'LocalTestUsersSeeder is restricted to a local MySQL database on loopback. No users were changed.'
            );
        }
    }

    private function saveTestUser(
        User $user,
        string $email,
        string $firstName,
        string $lastName,
        string $password
    ): void {
        if ($user->exists && $user->getAttribute('deleted_at') !== null) {
            throw new RuntimeException("Refusing to reactivate deleted test account {$email}.");
        }

        $user->forceFill([
            'first_name' => $firstName,
            'last_name'  => $lastName,
            'email'      => $email,
            'password'   => $password,
        ])->save();
    }
}
