<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One question changed by one version (Week 3): its state before and after,
 * as QuestionVersionService::stateOf() builds it. Null means the question was
 * not in the bank (not created yet, or hidden by Delete).
 */
class QuestionVersionItemIaudit extends Model
{
    protected $table = 'question_version_items_iaudit';

    protected $fillable = [
        'version_id',
        'question_id',
        'old_values',
        'new_values',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
    ];

    public function version(): BelongsTo
    {
        return $this->belongsTo(QuestionVersionIaudit::class, 'version_id');
    }
}
