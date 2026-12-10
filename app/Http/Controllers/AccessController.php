<?php

namespace App\Http\Controllers;

use App\Models\AuditTrailIaudit;
use App\Models\User;
use App\Models\UserRoleIaudit;
use App\Services\QuestionVersionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * The Access page (Week 4 of the database management module), as in the
 * mockup: the fixed permission matrix and who has which role. Administrators
 * only (the route needs manage-roles, since 2026-12-11): Directors and IPM
 * Consultants could only read the matrix here, so the page is left out of
 * their menu. The manage-roles checks below stay as a guard.
 *
 * - Nutrastat administrators (the other system's administrator role) are
 *   always Administrators here; they are listed but can't be given a role.
 *   A role row left from before they became one can still be removed.
 * - Only Nutrastat staff can be given a role (User::staff()), picked from a
 *   list, so a ship or head-office login never gets one.
 * - Nobody can change or remove their own role. With the Nutrastat
 *   administrators as the fallback, that replaces a "last Administrator"
 *   guard, which couldn't stop two admins demoting each other at once either.
 * - Every give, change and remove writes an audit trail row in the same
 *   transaction.
 */
class AccessController extends Controller
{
    /** Role rows listed per page. */
    private const PER_PAGE = 15;

    /** Columns read for a person shown on the page; deleted_at for User::isStaff(). */
    private const USER_COLUMNS = ['id', 'first_name', 'last_name', 'email', 'deleted_at'];

    public function index(Request $request): View
    {
        $data = [
            'roles'       => config('database-management.roles'),
            'permissions' => config('database-management.permissions'),
            'me'          => $request->user(),
            'myRole'      => $request->user()->databaseRole(),
        ];

        if (Gate::allows('manage-roles')) {
            $adminRole = config('database-management.shared_roles.administrator');
            $isAdmin = fn ($roles) => $roles->where('roles.name', $adminRole);

            $data['rows'] = UserRoleIaudit::with(['user' => fn ($user) => $user->select(self::USER_COLUMNS)->with('sharedRoles')])
                ->orderBy('id')
                ->paginate(self::PER_PAGE)
                ->withQueryString();
            $data['sharedAdmins'] = User::staff()->whereHas('sharedRoles', $isAdmin)
                ->orderBy('first_name')->orderBy('last_name')
                ->get(self::USER_COLUMNS);
            // Who can be given a role: staff with no role yet, who aren't administrators already.
            $data['candidates'] = User::staff()->whereDoesntHave('iauditRole')->whereDoesntHave('sharedRoles', $isAdmin)
                ->orderBy('first_name')->orderBy('last_name')
                ->get(self::USER_COLUMNS);
        }

        return view('access', $data);
    }

    /** Gives a staff member a role. */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer'],
            'role'    => ['required', Rule::in(array_keys(config('database-management.roles')))],
        ]);

        $user = User::staff()->find($validated['user_id']);
        if ($user === null) {
            return back()->withInput()->with('error', 'Only Nutrastat staff can be given a role.');
        }

        return $this->assign($request->user(), $user, $validated['role']);
    }

    /** Changes a role; $id is the role row's id. */
    public function update(Request $request, int $id): RedirectResponse
    {
        $row = UserRoleIaudit::findOrFail($id);

        $validated = $request->validate([
            'role' => ['required', Rule::in(array_keys(config('database-management.roles')))],
        ]);

        $user = User::staff()->find($row->user_id);
        if ($user === null) {
            return back()->with('error', 'Only Nutrastat staff can hold a role. Remove this one instead.');
        }

        return $this->assign($request->user(), $user, $validated['role']);
    }

    /** Removes a role; $id is the role row's id. */
    public function destroy(Request $request, int $id): RedirectResponse
    {
        $row = UserRoleIaudit::with('user')->findOrFail($id);

        return $this->assign($request->user(), $row->user, null, $row->user_id);
    }

    /**
     * Writes $user's role ($role null: removes it) and its audit trail row,
     * in one transaction. $user may be null only on removal, when the account
     * is gone from users; $userId then names it.
     */
    private function assign(User $actor, ?User $user, ?string $role, ?int $userId = null): RedirectResponse
    {
        $userId ??= $user->id;
        $name = $user ? (trim($user->first_name . ' ' . $user->last_name) ?: $user->email) : "User #{$userId}";

        if ($userId === $actor->id) {
            return back()->with('error', "You can't change or remove your own role.");
        }

        // Removal always goes through: a row whose holder later became a Nutrastat
        // administrator has no effect now, but would count again if they lost that role.
        if ($role !== null && $user?->isSharedAdministrator()) {
            return back()->with('error', "{$name} is already an Administrator in Nutrastat.");
        }

        $roles = config('database-management.roles');

        try {
            $changed = DB::transaction(function () use ($actor, $user, $userId, $role, $roles) {
                $row = UserRoleIaudit::where('user_id', $userId)->lockForUpdate()->first();
                $before = $row?->role;

                if ($before === $role) {
                    return false;
                }

                if ($role === null) {
                    $row->delete();
                } else {
                    UserRoleIaudit::updateOrCreate(['user_id' => $userId], ['role' => $role]);
                }

                AuditTrailIaudit::create([
                    'user_id' => $actor->id,
                    'action'  => 'role',
                    'record'  => Str::limit($user?->email ?? "User #{$userId}", QuestionVersionService::TEXT_LIMIT),
                    'changes' => [['label' => 'Role', 'before' => $roles[$before] ?? '—', 'after' => $roles[$role] ?? '—']],
                ]);

                return true;
            });
        } catch (Throwable $e) {
            Log::error('Role change failed', ['user_id' => $userId, 'role' => $role, 'exception' => $e]);

            return back()->with('error', 'The role could not be saved. Please try again.');
        }

        if (! $changed) {
            return back()->with('success', "No change to {$name}'s role.");
        }

        return back()->with('success', $role === null ? "{$name}'s role removed." : "{$name} is now {$roles[$role]}.");
    }
}
