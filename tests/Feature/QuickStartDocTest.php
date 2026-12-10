<?php

namespace Tests\Feature;

use Database\Seeders\Sprint2DemoSeeder;
use Database\Seeders\Sprint3DemoSeeder;
use Database\Seeders\Sprint4DemoSeeder;
use Tests\TestCase;

/**
 * Task #153: the README's quick start takes a new team member from a clone to a running app with demo
 * data. Docker does not run inside the tests, so this keeps the page honest against the files it
 * describes: the seeders and their accounts, the compose file, the CI workflow and the documents it
 * links to. A page that has drifted from them fails here, with what to change.
 */
class QuickStartDocTest extends TestCase
{
    private function readme(): string
    {
        return (string) file_get_contents(base_path('README.md'));
    }

    /** The quick start: from its heading to the next "## " heading. */
    private function quickStart(): string
    {
        $readme = $this->readme();
        $start = strpos($readme, '## Quick start');
        $this->assertNotFalse($start, 'README.md has a "Quick start" section.');

        $end = strpos($readme, "\n## ", $start + 1);

        return substr($readme, $start, ($end === false ? strlen($readme) : $end) - $start);
    }

    public function test_the_steps_are_the_commands_that_set_the_app_up_in_this_order(): void
    {
        $quickStart = $this->quickStart();
        $position = 0;

        foreach ([
            'git clone https://github.com/fgoksel/Gamified-University-Engagement-Platform.git',
            'cp .env.example .env',
            'docker compose up -d --build',
            'docker compose exec app composer install',
            'docker compose exec app php artisan key:generate',
            'docker compose exec app php artisan migrate',
            'docker compose exec app php artisan db:seed'."\n",
            'docker compose exec app php artisan db:seed --class=Sprint4DemoSeeder',
        ] as $command) {
            $found = strpos($quickStart, $command, $position);

            $this->assertNotFalse($found, "The quick start lacks, or has out of order: {$command}");
            $position = $found + strlen($command);
        }
    }

    public function test_the_seeders_it_names_do_what_it_says(): void
    {
        $this->assertTrue(class_exists(Sprint4DemoSeeder::class));

        // "One command gives all three": the Sprint 4 data builds on the Sprint 3 and Sprint 2 data.
        $source = (string) file_get_contents(base_path('database/seeders/Sprint4DemoSeeder.php'));
        $this->assertStringContainsString('$this->call(Sprint3DemoSeeder::class)', $source);
        $this->assertStringContainsString('$this->call(Sprint2DemoSeeder::class)', (string) file_get_contents(base_path('database/seeders/Sprint3DemoSeeder.php')));

        // "The first command adds the system admin and the ready-made roles."
        $database = (string) file_get_contents(base_path('database/seeders/DatabaseSeeder.php'));
        $this->assertStringContainsString('AdminUserSeeder::class', $database);
        $this->assertStringContainsString('ReadyMadeRolesSeeder::class', $database);
    }

    public function test_the_system_admin_it_names_is_the_one_of_the_environment_file(): void
    {
        $env = (string) file_get_contents(base_path('.env.example'));

        preg_match('/^ADMIN_EMAIL=(\S+)$/m', $env, $email);
        preg_match('/^APP_URL=(\S+)$/m', $env, $url);

        $this->assertStringContainsString("`{$email[1]}`", $this->quickStart());
        $this->assertStringContainsString("`APP_URL={$url[1]}`", $this->quickStart());
        $this->assertStringContainsString('<'.$url[1].'>', $this->quickStart(), 'the quick start opens the address of APP_URL');
    }

    public function test_every_demo_account_is_in_the_quick_start_and_no_other(): void
    {
        $seeded = [];

        foreach ([Sprint2DemoSeeder::PEOPLE, Sprint3DemoSeeder::PEOPLE, Sprint4DemoSeeder::PEOPLE] as $people) {
            foreach ($people as $person) {
                $seeded[] = $person[1];
            }
        }

        $quickStart = $this->quickStart();

        $this->assertSame(0, preg_match('/sprint[234]\.[a-z]+@(?!example\.test\b)/', $quickStart), 'A demo address of the quick start does not end in @example.test.');

        // Whole addresses, and the short form of the list of other students: `sprint2.bence`.
        preg_match_all('/`?(sprint[234]\.[a-z]+)(@example\.test)?`?/', $quickStart, $matches);
        $named = array_values(array_unique(array_map(fn (string $name) => $name.'@example.test', $matches[1])));

        sort($seeded);
        sort($named);

        $this->assertSame($seeded, $named, 'The demo accounts of the quick start and of the seeders differ.');
    }

    public function test_the_containers_and_addresses_are_the_ones_of_the_compose_file(): void
    {
        $compose = (string) file_get_contents(base_path('docker-compose.yml'));
        $quickStart = $this->quickStart();

        $services = $this->composeServices($compose);
        $started = array_keys(array_filter($services, fn (string $block) => ! str_contains($block, 'profiles:')));

        $this->assertCount(8, $started, 'The quick start says eight containers; update it when the compose file changes.');
        $this->assertStringContainsString('eight containers', $quickStart);

        foreach ($started as $service) {
            preg_match('/container_name: (\S+)/', $services[$service], $name);
            $this->assertStringContainsString('`'.$name[1].'`', $quickStart, "The quick start does not name the container {$name[1]}.");
        }

        foreach (['8081', '8025'] as $port) {
            $this->assertStringContainsString($port.':', $compose);
            $this->assertStringContainsString('localhost:'.$port, $quickStart);
        }
    }

    public function test_the_checks_it_lists_are_the_ones_ci_runs(): void
    {
        $ci = (string) file_get_contents(base_path('.github/workflows/ci.yml'));
        $readme = $this->readme();

        foreach ([
            './vendor/bin/pint --test' => 'vendor/bin/pint --test',
            'npm run lint' => 'npm run lint',
            'npm run format:check' => 'npm run format:check',
            'php artisan test' => 'php artisan test',
        ] as $inCi => $inReadme) {
            $this->assertStringContainsString($inCi, $ci, "CI no longer runs {$inCi}.");
            $this->assertStringContainsString($inReadme, $readme, "The README does not list {$inReadme}.");
        }

        $this->assertStringContainsString('workflow_dispatch', $ci, 'The README says how to start CI by hand.');
    }

    public function test_every_document_it_links_to_exists(): void
    {
        preg_match_all('/docs\/[a-z0-9-]+\.md/', $this->readme(), $matches);

        $this->assertNotEmpty($matches[0]);

        foreach (array_unique($matches[0]) as $document) {
            $this->assertFileExists(base_path($document), "README.md links to {$document}.");
        }
    }

    /**
     * The blocks of the compose file's services, by name.
     *
     * @return array<string, string>
     */
    private function composeServices(string $compose): array
    {
        $services = (string) preg_replace('/\nvolumes:.*$/s', '', substr($compose, strpos($compose, 'services:')));

        preg_match_all('/^  ([a-z]+):\n((?:    .*\n|\n)+)/m', $services, $blocks, PREG_SET_ORDER);

        return array_column($blocks, 2, 1);
    }
}
