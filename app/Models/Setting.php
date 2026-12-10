<?php

namespace App\Models;

use App\Enums\Feature;
use Illuminate\Database\Eloquent\Model;

/**
 * System-wide values a system admin changes (Task #56). The table holds one row at most;
 * without one, the defaults below apply.
 */
class Setting extends Model
{
    protected $fillable = ['hall_seconds', 'switches'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['hall_seconds' => 'integer', 'switches' => 'array'];
    }

    /** How long a leaderboard without its own time stays on the hall screen. */
    public static function hallSeconds(): int
    {
        return static::query()->value('hall_seconds') ?? Leaderboard::HALL_SECONDS;
    }

    public static function setHallSeconds(int $seconds): void
    {
        $row = static::query()->first() ?? new static;
        $row->hall_seconds = $seconds;
        $row->save();
    }

    /**
     * Whether a feature that waits for the professor's answer is on (Task #179). Off until set.
     */
    public static function isOn(Feature $feature): bool
    {
        $switches = static::query()->first()?->switches ?? [];

        return (bool) ($switches[$feature->value] ?? false);
    }

    public static function turn(Feature $feature, bool $on): void
    {
        $row = static::query()->first() ?? new static;
        $row->switches = [...($row->switches ?? []), $feature->value => $on];
        $row->save();
    }
}
