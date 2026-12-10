<?php

namespace Tests\Feature;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * A menu item can decide for itself when it is the current page: "match" in resources/js/navigation.js.
 * "Organized by me" reads the query (?view=applied), so every menu that asks an item must hand over the
 * query as well as the path.
 *
 * The phone's bottom bar once called match(path) alone. On Organized by me that threw "Cannot read
 * properties of undefined (reading 'get')" and the whole bar was not drawn: every organiser on a phone
 * lost the navigation on that page. There is no JavaScript test runner here, so this reads the Vue files.
 */
class NavigationActiveItemTest extends TestCase
{
    private const NAVIGATION = 'resources/js/navigation.js';

    public function test_every_menu_gives_an_item_the_query_as_well_as_the_path(): void
    {
        $calls = [];

        foreach ($this->vueFiles() as $path => $source) {
            // match( ... ) on its own, not "text.match(/regex/)"
            preg_match_all('/(?<![.\w])match\(([^)]*)\)/', $source, $found, PREG_OFFSET_CAPTURE);

            foreach ($found[1] as [$arguments, $offset]) {
                $calls[$path.':'.(substr_count($source, "\n", 0, $offset) + 1)] = $arguments;
            }
        }

        // The sidebar and the phone's bottom bar. A third menu would be found too.
        $this->assertGreaterThanOrEqual(2, count($calls), 'Expected the sidebar and the bottom bar to ask an item with match().');

        foreach ($calls as $where => $arguments) {
            $this->assertStringContainsString('currentQuery', $arguments, "{$where}: match({$arguments}) gets no query. Use match(currentPath.value, currentQuery.value).");
        }
    }

    public function test_an_item_reads_the_query_so_the_check_above_still_matters(): void
    {
        $this->assertMatchesRegularExpression(
            '/match:\s*\(path,\s*query\)/',
            file_get_contents(base_path(self::NAVIGATION)),
            'No item reads the query any more. If that is on purpose, this test and NavigationActiveItemTest can go.'
        );
    }

    /**
     * @return array<string, string> path => source
     */
    private function vueFiles(): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('resources/js'), FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file->getExtension() === 'vue') {
                $files[str_replace(base_path().'/', '', $file->getPathname())] = file_get_contents($file->getPathname());
            }
        }

        ksort($files);

        return $files;
    }
}
