<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A course challenge (Sprint 5, U27, P5): a shared goal for an area. See App\Services\Challenges.
 */
class Challenge extends Model
{
    protected $fillable = [
        'topic_id', 'title', 'events_required', 'share_percent', 'ends_on', 'badge_name', 'badge_icon',
        'achieved_at', 'created_by_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['ends_on' => 'date', 'achieved_at' => 'datetime', 'events_required' => 'integer', 'share_percent' => 'integer'];
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }
}
