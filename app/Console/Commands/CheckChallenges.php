<?php

namespace App\Console\Commands;

use App\Services\Challenges;
use Illuminate\Console\Command;

/**
 * Sprint 5 (U27): mark the course challenges whose share is reached and tell their students.
 */
class CheckChallenges extends Command
{
    protected $signature = 'challenges:check';

    protected $description = 'Mark the course challenges that are reached and tell their students';

    public function handle(Challenges $challenges): int
    {
        $this->info($challenges->checkAll().' challenge(s) reached.');

        return self::SUCCESS;
    }
}
