<?php

namespace Tests\Feature\Badges;

use Tests\TestCase;

/**
 * Task #141: docs/badge-progress.md is a design for the team and the professor. It points at the code
 * a builder would start from, and says what the application does today. This keeps those pointers true:
 * a file that moves, or a method that goes, fails here instead of leaving the design pointing nowhere.
 */
class BadgeProgressDocTest extends TestCase
{
    private function design(): string
    {
        return (string) file_get_contents(base_path('docs/badge-progress.md'));
    }

    public function test_every_file_the_design_points_to_exists(): void
    {
        preg_match_all('/`((?:app|resources|database|routes|tests|docs)\/[A-Za-z0-9_\/.-]+\.(?:php|vue|js|md))`/', $this->design(), $matches);

        $this->assertNotEmpty($matches[1], 'The design lists the code to start from.');

        foreach (array_unique($matches[1]) as $path) {
            $this->assertFileExists(base_path($path), "docs/badge-progress.md points to {$path}.");
        }
    }

    public function test_what_it_says_about_today_is_what_the_code_does(): void
    {
        $home = (string) file_get_contents(base_path('app/Services/StudentHome.php'));
        $gallery = (string) file_get_contents(base_path('app/Http/Controllers/BadgeGalleryController.php'));

        // Two states, "take part" and "apply", and no bar.
        $this->assertStringContainsString("'how' => \$attending !== null ? 'attend' : 'apply'", $home);
        $this->assertStringNotContainsString('progress', strtolower((string) file_get_contents(base_path('resources/js/Components/Home/NextBadge.vue'))));

        // The gallery: at most 24 badges still to win, soonest first, with how rare each is.
        $this->assertStringContainsString('private const TO_WIN = 24;', $gallery);
        $this->assertStringContainsString('sortBy(fn (Badge $badge) => $badge->event->event_starts_at)', $gallery);
        $this->assertStringContainsString('private function rarity', $gallery);

        // The pieces option B would use.
        $this->assertStringContainsString('function scopeCounting', (string) file_get_contents(base_path('app/Models/PointTransaction.php')));
        $this->assertStringContainsString('function studentTotals', (string) file_get_contents(base_path('app/Services/PointCalculationService.php')));
        $this->assertStringContainsString('BadgeAwards', (string) file_get_contents(base_path('app/Services/PointLedger.php')));
    }

    public function test_the_design_asks_the_questions_and_leaves_room_for_the_answers(): void
    {
        $design = $this->design();

        foreach (['Q1', 'Q2', 'Q3', 'Q4', 'Q5'] as $question) {
            $this->assertMatchesRegularExpression("/^\\| {$question} \\| .+ \\| .+ \\| *\\|\$/m", $design, "{$question} has a question, a suggestion and an empty Answer column.");
        }

        $this->assertStringContainsString('## Recommendation', $design);
        $this->assertStringContainsString('## Follow-up tasks', $design);
    }

    public function test_the_badges_document_links_to_the_design(): void
    {
        $this->assertStringContainsString('docs/badge-progress.md', (string) file_get_contents(base_path('docs/badges.md')));
    }
}
