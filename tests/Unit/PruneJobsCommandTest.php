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

use Illuminate\Support\Facades\DB;
use PapiAI\Core\JobStatus;
use PapiAI\Laravel\Queue\LaravelQueue;

/**
 * @param array<string, mixed> $with
 */
function trackedJob(string $id, DateTimeInterface $lastChanged, array $with = []): void
{
    DB::table($with['table'] ?? 'papi_jobs')->insert([
        'id' => $id,
        'status' => $with['status'] ?? JobStatus::COMPLETED,
        'payload' => '{"prompt":"Hi"}',
        'created_at' => $lastChanged,
        'updated_at' => $lastChanged,
    ]);
}

describe('papi:prune-jobs', function (): void {
    beforeEach(function (): void {
        $this->createPackageTables();
    });

    it('deletes the jobs that last changed more than a day ago', function (): void {
        trackedJob('old', now()->subHours(25));
        trackedJob('recent', now()->subHours(23));

        $this->artisan('papi:prune-jobs')
            ->expectsOutputToContain('Deleted 1 agent job record(s).')
            ->assertSuccessful();

        expect(DB::table('papi_jobs')->pluck('id')->all())->toBe(['recent']);
    });

    it('keeps them for as many hours as it is told', function (): void {
        trackedJob('two-hours-old', now()->subHours(2));
        trackedJob('fresh', now()->subMinutes(10));

        $this->artisan('papi:prune-jobs', ['--hours' => 1])->assertSuccessful();

        expect(DB::table('papi_jobs')->pluck('id')->all())->toBe(['fresh']);
    });

    it('deletes an old job whatever became of it', function (string $status): void {
        trackedJob('old', now()->subDays(3), ['status' => $status]);

        $this->artisan('papi:prune-jobs');

        expect(DB::table('papi_jobs')->count())->toBe(0);
    })->with([JobStatus::PENDING, JobStatus::RUNNING, JobStatus::COMPLETED, JobStatus::FAILED]);

    it('refuses a number of hours that is not one', function (string $hours): void {
        trackedJob('old', now()->subDays(3));

        $this->artisan('papi:prune-jobs', ['--hours' => $hours])
            ->expectsOutputToContain('The --hours option must be a whole number of hours, zero or more.')
            ->assertFailed();

        expect(DB::table('papi_jobs')->count())->toBe(1);
    })->with(['soon', '-1', '1.5', '']);
});

describe('LaravelQueue pruning', function (): void {
    it('prunes the table it was given', function (): void {
        $this->app['config']->set('papi.queue.table', 'agent_jobs');
        $this->createPackageTables();
        trackedJob('old', now()->subDays(3), ['table' => 'agent_jobs']);

        $this->artisan('papi:prune-jobs')->assertSuccessful();

        expect(DB::table('agent_jobs')->count())->toBe(0);
    });

    it('reports how many it deleted', function (): void {
        $this->createPackageTables();
        trackedJob('a', now()->subDays(3));
        trackedJob('b', now()->subDays(2));
        trackedJob('c', now());

        expect((new LaravelQueue())->prune(now()->subDay()))->toBe(2);
    });
});
