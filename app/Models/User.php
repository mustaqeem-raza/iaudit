<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, HasApiTokens, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /*
     * Database management roles (Week 4). The guard keeps the logged-in user
     * for the whole request, so the two relations below are loaded once per
     * request (two small queries), however many permission checks a page makes.
     */

    /** The user's iAudit role, given on the Access page. */
    public function iauditRole(): HasOne
    {
        return $this->hasOne(UserRoleIaudit::class);
    }

    /** The user's roles in the other Nutrastat system (shared spatie tables), read only. */
    public function sharedRoles(): BelongsToMany
    {
        $shared = config('database-management.shared_roles');

        return $this->belongsToMany(SharedRole::class, 'model_has_roles', 'model_id', 'role_id')
            ->wherePivot('model_type', $shared['model_type'])
            ->where('roles.guard_name', $shared['guard']);
    }

    /** Nutrastat staff, the only users who can hold an iAudit role. users rows are soft-deleted by deleted_at. */
    public function scopeStaff(Builder $query): Builder
    {
        return $query->whereNull('deleted_at')
            ->whereHas('sharedRoles', fn ($roles) => $roles->whereIn('roles.name', config('database-management.shared_roles.staff')));
    }

    /** Holds the other system's administrator role, which makes them an iAudit Administrator. */
    public function isSharedAdministrator(): bool
    {
        return $this->deleted_at === null
            && $this->sharedRoles->contains('name', config('database-management.shared_roles.administrator'));
    }

    /** Nutrastat staff: holds one of the shared staff roles. */
    public function isStaff(): bool
    {
        return $this->deleted_at === null
            && $this->sharedRoles->pluck('name')->intersect(config('database-management.shared_roles.staff'))->isNotEmpty();
    }

    /**
     * The user's database management role (a key of config('database-management.roles')),
     * or null for none. A Nutrastat administrator is always an Administrator; anyone
     * else needs a role row, which counts only while they are still staff.
     */
    public function databaseRole(): ?string
    {
        if ($this->isSharedAdministrator()) {
            return 'administrator';
        }

        $role = $this->isStaff() ? $this->iauditRole?->role : null;

        return $role !== null && array_key_exists($role, config('database-management.roles')) ? $role : null;
    }
}
