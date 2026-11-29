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

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use PapiAI\Core\Agent;
use PapiAI\Core\AgentJob;
use PapiAI\Core\Contracts\ConversationStoreInterface;
use PapiAI\Core\Contracts\QueueInterface;
use PapiAI\Core\Conversation;

describe('The package migrations', function (): void {
    it('stay out of an application that has not published them', function (): void {
        $this->artisan('migrate')->assertSuccessful();

        expect(Schema::hasTable('papi_jobs'))->toBeFalse();
        expect(Schema::hasTable('papi_conversations'))->toBeFalse();
    });

    it('are published into the application, whose next migrate creates both tables', function (): void {
        $published = [
            database_path('migrations/2026_11_29_000000_create_papi_jobs_table.php'),
            database_path('migrations/2026_11_29_000001_create_papi_conversations_table.php'),
        ];

        try {
            $this->artisan('vendor:publish', ['--tag' => 'papi-migrations'])->assertSuccessful();
            $arePublished = array_map(File::exists(...), $published);
            $this->artisan('migrate')->assertSuccessful();
        } finally {
            File::delete($published);
        }

        expect($arePublished)->toBe([true, true]);
        expect(Schema::hasTable('papi_jobs'))->toBeTrue();
        expect(Schema::hasTable('papi_conversations'))->toBeTrue();
    });

    it('create the queue table', function (): void {
        $this->createPackageTables();

        expect(Schema::getColumnListing('papi_jobs'))
            ->toBe(['id', 'status', 'payload', 'result', 'error', 'created_at', 'updated_at']);
    });

    it('create the conversation table', function (): void {
        $this->createPackageTables();

        expect(Schema::getColumnListing('papi_conversations'))->toBe(['id', 'data', 'updated_at']);
    });

    it('let a first job be dispatched and a first conversation be saved', function (): void {
        $this->app['config']->set('queue.default', 'sync');
        $this->app['config']->set('papi.conversation.store', 'eloquent');
        $this->createPackageTables();
        $queue = $this->app->make(QueueInterface::class);
        $conversations = $this->app->make(ConversationStoreInterface::class);

        $status = $queue->status($queue->dispatch(new AgentJob(Agent::class, 'Capital of Portugal?')));
        $conversations->save('chat-1', (new Conversation())->addUser('Hello'));

        expect($status->result?->text)->toBe('test');
        expect($conversations->load('chat-1')?->getMessages())->toHaveCount(1);
    });

    it('name the tables as the application configured them', function (): void {
        $this->app['config']->set('queue.default', 'sync');
        $this->app['config']->set('papi.queue.table', 'agent_jobs');
        $this->app['config']->set('papi.conversation', ['store' => 'eloquent', 'table' => 'chats']);
        $this->createPackageTables();

        $this->app->make(QueueInterface::class)->dispatch(new AgentJob(Agent::class, 'Hi'));
        $this->app->make(ConversationStoreInterface::class)->save('chat-1', new Conversation());

        expect(Schema::hasTable('papi_jobs'))->toBeFalse();
        expect(Schema::hasTable('papi_conversations'))->toBeFalse();
        expect(DB::table('agent_jobs')->count())->toBe(1);
        expect(DB::table('chats')->count())->toBe(1);
    });

    it('fall back to the usual names for a config published before the tables could be named', function (): void {
        $this->app['config']->set('papi.queue', []);
        $this->app['config']->set('papi.conversation', ['store' => 'eloquent']);
        $this->createPackageTables();

        $this->app->make(ConversationStoreInterface::class)->save('chat-1', new Conversation());

        expect(Schema::hasTable('papi_jobs'))->toBeTrue();
        expect(DB::table('papi_conversations')->count())->toBe(1);
    });

    it('leave alone a table the application created itself', function (): void {
        Schema::create('papi_jobs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('status');
            $table->string('tenant');
        });

        $this->createPackageTables();

        expect(Schema::getColumnListing('papi_jobs'))->toBe(['id', 'status', 'tenant']);
    });

    it('drop their tables when rolled back', function (): void {
        $this->createPackageTables();

        $this->artisan('migrate:rollback', ['--path' => $this->packageMigrations(), '--realpath' => true])->assertSuccessful();

        expect(Schema::hasTable('papi_jobs'))->toBeFalse();
        expect(Schema::hasTable('papi_conversations'))->toBeFalse();
    });
});
