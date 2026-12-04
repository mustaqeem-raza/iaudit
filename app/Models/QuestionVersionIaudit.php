<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One version of the question bank (Week 3): written by
 * QuestionVersionService::record() for every save, import and restore. The
 * questions it changed are its items; read a version's full content with
 * QuestionVersionService::stateAt().
 */
class QuestionVersionIaudit extends Model
{
    /** What made a version: action => label, as the Versions page shows it. */
    public const ACTIONS = [
        'start'      => 'Start of history',
        'create'     => 'Added',
        'edit'       => 'Edited',
        'retire'     => 'Retired',
        'reactivate' => 'Reactivated',
        'delete'     => 'Deleted',
        'import'     => 'Imported',
        'restore'    => 'Restored',
    ];

    protected $table = 'question_versions_iaudit';

    protected $fillable = [
        'number',
        'action',
        'note',
        'user_id',
        'restored_from',
        'file_name',
        'question_count',
        'active_count',
        'change_count',
    ];

    protected $casts = [
        'number'         => 'integer',
        'user_id'        => 'integer',
        'restored_from'  => 'integer',
        'question_count' => 'integer',
        'active_count'   => 'integer',
        'change_count'   => 'integer',
    ];

    /** The questions this version changed, with their state before and after. */
    public function items(): HasMany
    {
        return $this->hasMany(QuestionVersionItemIaudit::class, 'version_id');
    }

    /** Who made the change; null for the automatic first version. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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
