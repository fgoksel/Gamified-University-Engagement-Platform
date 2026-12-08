<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An organiser's saved event template (Sprint 5, U8): the details of an event and how long it lasts,
 * without dates. Only its owner sees and uses it.
 */
class EventTemplate extends Model
{
    /** The fields of the event form a template keeps; dates are kept as lengths of time instead. */
    public const FIELDS = [
        'title', 'description', 'location', 'topic_tag_id', 'category', 'owning_topic_id', 'audience_topic_id',
        'capacity', 'application_type', 'points_value', 'is_hidden', 'qr_enabled',
    ];

    protected $fillable = ['user_id', 'name', 'fields'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['fields' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
