<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A user's iAudit role (Week 4): a key of config('database-management.roles').
 * Given, changed and removed on the Access page (AccessController). It counts
 * only while the user is Nutrastat staff; see User::databaseRole().
 */
class UserRoleIaudit extends Model
{
    protected $table = 'user_roles_iaudit';

    protected $fillable = [
        'user_id',
        'role',
    ];

    protected $casts = [
        'user_id' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
