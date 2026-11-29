<?php

/*
 * This file is part of PapiAI,
 * A simple but powerful PHP library for building AI agents.
 *
 * (c) Marcello Duarte <marcello.duarte@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PapiAI\Laravel\Console;

use Illuminate\Console\Command;
use PapiAI\Laravel\Queue\LaravelQueue;

/**
 * Deletes the records of queued agent jobs that have not changed for a while.
 *
 * The records hold prompts and answers, and nothing else removes them.
 */
final class PruneJobsCommand extends Command
{
    /** @var string */
    protected $signature = 'papi:prune-jobs {--hours=24 : Delete the jobs that last changed more than this many hours ago}';

    /** @var string */
    protected $description = 'Delete the records of old queued agent jobs';

    public function handle(LaravelQueue $queue): int
    {
        $hours = (string) $this->option('hours');

        if (!ctype_digit($hours)) {
            $this->error('The --hours option must be a whole number of hours, zero or more.');

            return self::FAILURE;
        }

        $this->info(sprintf('Deleted %d agent job record(s).', $queue->prune(now()->subHours((int) $hours))));

        return self::SUCCESS;
    }
}
