<?php

namespace Tests\Feature;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * Task #145: one button component. Every button, and every link that looks like one, is the Btn
 * component, so a change of look is made once, a button that sends something shows its spinner
 * and cannot be sent twice, and a question to the person is asked in the app's own dialog.
 *
 * These tests read the Vue files and fail when a screen goes back to copying the look of a button,
 * misspells a variant, forgets the spinner on a submit button or asks through the browser. The
 * rules are written in docs/design-system.md (Buttons).
 */
class ButtonComponentTest extends TestCase
{
    private const BTN = 'resources/js/Components/Topics/Btn.vue';

    private const DOC = 'docs/design-system.md';

    /**
     * Submit buttons that need no spinner. A search only reads: the page answers at once and nothing
     * is changed by pressing it twice.
     */
    private const NO_SPINNER = [
        'resources/js/Pages/Topics/Explorer.vue' => 'The filter of an area branch is a search.',
    ];

    public function test_no_screen_copies_the_look_of_a_button(): void
    {
        $copies = [];

        foreach ($this->vueFiles() as $path => $source) {
            if ($path === self::BTN) {
                continue;
            }

            foreach ($this->openingTags($source, ['button', 'Link', 'a']) as [$tag, $offset]) {
                if (! preg_match('/\sclass="([^"]*)"/', $tag, $class)) {
                    continue;
                }

                if ($this->looksLikeAButton(preg_split('/\s+/', trim($class[1])))) {
                    $copies[] = $path.':'.$this->line($source, $offset);
                }
            }

            // The same look kept in a script constant and put on an element with :class
            preg_match_all('/"([^"\n]*)"/', $this->script($source), $strings);

            foreach ($strings[1] as $string) {
                $classes = preg_split('/\s+/', trim($string));

                if (in_array('inline-flex', $classes, true) && $this->looksLikeAButton($classes)) {
                    $copies[] = $path.': "'.mb_substr($string, 0, 60).'..."';
                }
            }
        }

        $this->assertSame([], $copies, "These copy the look of a button. Use <Btn> (docs/design-system.md, Buttons):\n".implode("\n", $copies));
    }

    public function test_every_variant_in_use_exists(): void
    {
        $known = $this->variants();
        $wrong = [];

        foreach ($this->vueFiles() as $path => $source) {
            foreach ($this->openingTags($source, ['Btn']) as [$tag, $offset]) {
                if (preg_match('/\svariant="([^"]*)"/', $tag, $variant) && ! in_array($variant[1], $known, true)) {
                    $wrong[] = $path.':'.$this->line($source, $offset).' variant="'.$variant[1].'"';
                }
            }
        }

        $this->assertSame([], $wrong, 'Btn knows only: '.implode(', ', $known)."\n".implode("\n", $wrong));
    }

    public function test_a_submit_button_shows_the_spinner(): void
    {
        $missing = [];

        foreach ($this->vueFiles() as $path => $source) {
            if (array_key_exists($path, self::NO_SPINNER)) {
                continue;
            }

            foreach ($this->openingTags($source, ['Btn']) as [$tag, $offset]) {
                if (str_contains($tag, 'type="submit"') && ! preg_match('/\s:?loading\b/', $tag)) {
                    $missing[] = $path.':'.$this->line($source, $offset);
                }
            }
        }

        $this->assertSame([], $missing, "A submit button needs :loading (form.processing), so it spins and cannot be sent twice:\n".implode("\n", $missing));
    }

    public function test_nothing_asks_through_the_browser(): void
    {
        $popups = [];

        foreach ($this->vueFiles() + $this->scriptFiles() as $path => $source) {
            if (preg_match_all('/(?<![\w.$])(?:window\.)?(?:confirm|alert|prompt)\s*\(/', $source, $found, PREG_OFFSET_CAPTURE)) {
                foreach ($found[0] as [$text, $offset]) {
                    $popups[] = $path.':'.$this->line($source, $offset).' '.trim($text);
                }
            }
        }

        $this->assertSame([], $popups, "Ask in the app's own dialog (ConfirmDialog), not in a browser pop-up:\n".implode("\n", $popups));
    }

    public function test_there_is_one_button_component(): void
    {
        $this->assertFileDoesNotExist(base_path('resources/js/Components/PrimaryButton.vue'), 'PrimaryButton became <Btn variant="primary" block type="submit">.');

        foreach ($this->vueFiles() as $path => $source) {
            $this->assertStringNotContainsString('PrimaryButton', $source, "{$path} still uses PrimaryButton.");
        }
    }

    public function test_the_design_system_lists_every_variant(): void
    {
        $doc = file_get_contents(base_path(self::DOC));

        $this->assertStringContainsString('## Buttons', $doc);

        foreach ($this->variants() as $variant) {
            $this->assertStringContainsString("| `{$variant}`", $doc, "docs/design-system.md does not list the button variant \"{$variant}\".");
        }

        foreach (['useSend', 'ConfirmDialog', 'loading'] as $word) {
            $this->assertStringContainsString($word, $doc, "docs/design-system.md should explain {$word}.");
        }
    }

    /**
     * Filled brand button, or an outlined one: a rounded-control with side padding and either the
     * brand fill or the border. Inputs and selects have the border too, but they are not a button,
     * a link or an anchor, and the scan only looks at those. A block "flex" element is a row (a
     * list item that is a link), not a button, which sits in the line of text as inline-flex.
     *
     * @param  array<int, string>  $classes
     */
    private function looksLikeAButton(array $classes): bool
    {
        return ! in_array('flex', $classes, true)
            && in_array('rounded-control', $classes, true)
            && (bool) array_filter($classes, fn ($class) => preg_match('/^px-\d/', $class))
            && (in_array('bg-primary', $classes, true) || (in_array('border', $classes, true) && in_array('border-line', $classes, true)));
    }

    /**
     * The variants Btn knows: the keys of its `styles` table.
     *
     * @return array<int, string>
     */
    private function variants(): array
    {
        $source = file_get_contents(base_path(self::BTN));

        $this->assertSame(1, preg_match('/const styles = \{(.*?)\n\};/s', $source, $block), 'Btn.vue has no styles table.');
        preg_match_all('/^\s*"?([a-z-]+)"?:\s*\n?\s*"/m', $block[1], $keys);

        $this->assertNotEmpty($keys[1]);

        return $keys[1];
    }

    /**
     * The opening tags of the given elements, as [text, offset]. A ">" inside an attribute value
     * (v-if="a > b", @click="x => y") does not end the tag.
     *
     * @param  array<int, string>  $names
     * @return array<int, array{0: string, 1: int}>
     */
    private function openingTags(string $source, array $names): array
    {
        $tags = [];
        $pattern = '/<('.implode('|', $names).')(?=[\s>\/])/';

        preg_match_all($pattern, $source, $starts, PREG_OFFSET_CAPTURE);

        foreach ($starts[0] as [$start, $offset]) {
            $quote = null;
            $end = $offset + strlen($start);

            for ($length = strlen($source); $end < $length; $end++) {
                $character = $source[$end];

                if ($quote !== null) {
                    $quote = $character === $quote ? null : $quote;
                } elseif ($character === '"' || $character === "'") {
                    $quote = $character;
                } elseif ($character === '>') {
                    break;
                }
            }

            $tags[] = [substr($source, $offset, $end - $offset + 1), $offset];
        }

        return $tags;
    }

    private function script(string $source): string
    {
        return preg_match('/<script[^>]*>(.*?)<\/script>/s', $source, $script) ? $script[1] : '';
    }

    private function line(string $source, int $offset): int
    {
        return substr_count($source, "\n", 0, $offset) + 1;
    }

    /**
     * @return array<string, string> path => source
     */
    private function vueFiles(): array
    {
        return $this->files('vue');
    }

    /**
     * @return array<string, string> path => source
     */
    private function scriptFiles(): array
    {
        return $this->files('js');
    }

    /**
     * @return array<string, string> path => source
     */
    private function files(string $extension): array
    {
        $files = [];
        $folder = base_path('resources/js');
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file->getExtension() === $extension) {
                $files[str_replace(base_path().'/', '', $file->getPathname())] = file_get_contents($file->getPathname());
            }
        }

        ksort($files);

        return $files;
    }
}
