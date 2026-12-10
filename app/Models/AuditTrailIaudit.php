<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row of the audit trail (Week 4): who did what to which record, with the
 * before and after values. QuestionVersionService::storeVersion() writes the
 * question rows with each version; AccessController writes role changes.
 */
class AuditTrailIaudit extends Model
{
    /** What a row records: action => label, in the order the filter chips show them. */
    public const ACTIONS = [
        'created'     => 'Created',
        'updated'     => 'Updated',
        'retired'     => 'Retired',
        'reactivated' => 'Reactivated',
        'deleted'     => 'Deleted',
        'imported'    => 'Imported',
        'restored'    => 'Restored',
        'removed'     => 'Removed',
        'role'        => 'Role changed',
        'start'       => 'Start of history',
    ];

    protected $table = 'audit_trail_iaudit';

    protected $fillable = [
        'user_id',
        'action',
        'record',
        'version_id',
        'detail',
        'changes',
    ];

    protected $casts = [
        'user_id'    => 'integer',
        'version_id' => 'integer',
        'changes'    => 'array',
    ];

    /** Who made the change; null for the automatic first version. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The version that made the change; null for a role change. */
    public function version(): BelongsTo
    {
        return $this->belongsTo(QuestionVersionIaudit::class, 'version_id');
    }

    /** The name shown for who made the change. users has first_name and last_name, no name. */
    public function byName(): string
    {
        if ($this->user === null) {
            return $this->user_id === null ? 'System' : 'User #' . $this->user_id;
        }

        return trim($this->user->first_name . ' ' . $this->user->last_name) ?: $this->user->email;
    }
}
