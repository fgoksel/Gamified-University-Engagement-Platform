<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * docs/design-system.md: information is at least 14px (`text-sm`). `text-xs` (12px) is only for
 * capital labels and counters. These are the pages that were fixed; the rest of the app still has
 * `text-xs` to go through.
 */
class MinimumTextSizeTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function fixedPages(): array
    {
        return array_map(fn ($page) => [$page], [
            'access tab' => 'Components/Topics/AccessPanel.vue',
            'area sidebar' => 'Pages/Topics/Explorer.vue',
            'area tree' => 'Components/Topics/TopicTreeNode.vue',
            'change role dialog' => 'Components/Topics/ChangeRoleDialog.vue',
            'role powers list' => 'Components/Topics/CapabilityList.vue',
            'scanner' => 'Pages/Events/Scan.vue',
            'applicants' => 'Pages/Events/Applicants.vue',
            'tag requests' => 'Pages/TopicTagRequests/Index.vue',
        ]);
    }

    #[DataProvider('fixedPages')]
    public function test_the_page_has_no_twelve_pixel_text_except_capital_labels(string $page): void
    {
        $small = collect(explode("\n", File::get(base_path("resources/js/$page"))))
            ->filter(fn ($line) => preg_match('/\btext-xs\b/', $line) && ! str_contains($line, 'uppercase'));

        $this->assertEmpty($small->all(), "$page has text-xs outside a capital label.");
    }

    public function test_the_rule_is_in_the_design_system(): void
    {
        $this->assertStringContainsString('Information is at least 14px', File::get(base_path('docs/design-system.md')));
    }
}
