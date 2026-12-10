<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A role in the other Nutrastat system (the shared spatie "roles" table, used
 * with model_has_roles). Read only: that system owns these tables, so iAudit
 * never writes them. Reached through User::sharedRoles(); the names iAudit
 * looks for are in config('database-management.shared_roles').
 */
class SharedRole extends Model
{
    protected $table = 'roles';

    protected $fillable = [];
}
