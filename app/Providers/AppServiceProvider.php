<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Schema::defaultStringLength(191);

        // The admin panel has no Tailwind, so links() uses the project's own
        // plain view (resources/views/pagination.blade.php, styled by admin.css).
        Paginator::defaultView('pagination');
        Paginator::defaultSimpleView('pagination::simple-default');

        // Database management permissions (Week 4): one gate per entry of the
        // fixed matrix in config/database-management.php. The deny message is
        // what the 403 page shows, and what views print through Gate::inspect(),
        // so no role names are written in Blade.
        $roles = config('database-management.roles');
        foreach (config('database-management.permissions') as $gate => $permission) {
            $message = 'You need the ' . Arr::join(Arr::only($roles, $permission['roles']), ', ', ' or ')
                . ' role to ' . lcfirst($permission['label']) . '.';

            Gate::define($gate, fn (User $user) => in_array($user->databaseRole(), $permission['roles'], true)
                ? Response::allow()
                : Response::deny($message));
        }
    }
}
