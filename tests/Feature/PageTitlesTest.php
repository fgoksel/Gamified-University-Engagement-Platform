<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * WCAG 2.4.2: the tab, the history and a screen reader name the page first and the application
 * last. A page gets its title from its layout (`layout: { title }`), or sets it itself with
 * <Head :title> (the event, the areas, the print sheet and the two screens). The browser part, the
 * layouts joining the name, is checked in tests/js/page-title.test.mjs.
 */
class PageTitlesTest extends TestCase
{
    private function source(string $path): string
    {
        return File::get(base_path("resources/js/$path"));
    }

    /**
     * The English title a page's layout declares, or null when the page sets <Head> itself.
     */
    private function layoutTitle(string $path): ?string
    {
        if (! preg_match('/layout:\s*\{[^}]*?title:\s*t\(\s*"([^"]+)"/s', $this->source($path), $found)) {
            return null;
        }

        return json_decode(File::get(base_path('lang/en.json')), true)[$found[1]] ?? null;
    }

    /**
     * @return array<string, string>
     */
    private function pages(): array
    {
        $pages = [];

        foreach (File::allFiles(base_path('resources/js/Pages')) as $file) {
            $pages['Pages/'.str_replace('\\', '/', $file->getRelativePathname())] = $file->getRealPath();
        }

        return $pages;
    }

    #[DataProvider('threePages')]
    public function test_a_page_has_its_own_title(string $page, string $title): void
    {
        $this->assertSame($title, $this->layoutTitle($page));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function threePages(): array
    {
        return [
            'organized by me' => ['Pages/Events/Organized.vue', 'Organized by me'],
            'all events' => ['Pages/Events/Index.vue', 'All events'],
            'profile' => ['Pages/Profile/Edit.vue', 'Profile settings'],
        ];
    }

    public function test_every_page_has_a_title_and_no_two_pages_share_one(): void
    {
        $titles = [];

        foreach (array_keys($this->pages()) as $page) {
            // The pages that set <Head> themselves have a title of their own, checked below.
            if (str_contains($this->source($page), '<Head')) {
                continue;
            }

            $title = $this->layoutTitle($page);

            $this->assertNotEmpty($title, "$page has no title.");
            $titles[$title][] = $page;
        }

        foreach ($titles as $title => $pages) {
            $this->assertCount(1, $pages, "\"$title\" is the title of: ".implode(', ', $pages));
        }
    }

    public function test_the_event_page_is_named_by_the_event_and_the_layouts_add_the_application(): void
    {
        $this->assertStringContainsString('pageTitle(event.title', $this->source('Pages/Events/Show.vue'));

        foreach (['AppLayout', 'AuthLayout', 'GuestLayout'] as $layout) {
            $this->assertStringContainsString('<Head :title="pageTitle(title', $this->source("Layouts/$layout.vue"), $layout);
        }
    }

    public function test_the_pages_that_name_their_own_tab_still_do(): void
    {
        foreach (['Print/EventQrCodes', 'Screen/AttendanceQr', 'Screen/Hall'] as $page) {
            $source = $this->source("Pages/$page.vue");

            $this->assertStringContainsString('<Head', $source, $page);
            $this->assertStringNotContainsString('document.title', $source, $page);
        }
    }
}
