<?php

namespace App\Enums;

/**
 * The Sprint 5 features that wait for the professor's answer (Task #179): built, and switched off
 * until the professor says yes (Settings → Optional features). Each case names the question it waits for.
 */
enum Feature: string
{
    /** P2: boards and the hall screen show how places changed since last week. */
    case Movement = 'movement';

    /** P3: the hall screen shows the week's new badges, by Neptun code. */
    case HallBadgeStrip = 'hall_badge_strip';

    /** P4: students save a semester recap image and print an activity summary. */
    case Recap = 'recap';

    /** P5: an area sets a shared goal that gives everyone in it a badge. */
    case Challenges = 'challenges';

    /** P6: event reminders are on for new accounts, with an off switch in Profile. */
    case RemindersOn = 'reminders_default_on';

    public function question(): string
    {
        return match ($this) {
            self::Movement => 'P2',
            self::HallBadgeStrip => 'P3',
            self::Recap => 'P4',
            self::Challenges => 'P5',
            self::RemindersOn => 'P6',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Movement => __('features.movement.label'),
            self::HallBadgeStrip => __('features.hall_badge_strip.label'),
            self::Recap => __('features.recap.label'),
            self::Challenges => __('features.challenges.label'),
            self::RemindersOn => __('features.reminders_default_on.label'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Movement => __('features.movement.description'),
            self::HallBadgeStrip => __('features.hall_badge_strip.description'),
            self::Recap => __('features.recap.description'),
            self::Challenges => __('features.challenges.description'),
            self::RemindersOn => __('features.reminders_default_on.description'),
        };
    }
}
