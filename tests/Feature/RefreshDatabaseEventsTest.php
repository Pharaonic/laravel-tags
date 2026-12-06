<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\Tags\Events\TagCreated;
use Pharaonic\Laravel\Tags\Events\TagsAttached;
use Pharaonic\Laravel\Tags\Events\TagsDetached;
use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Models\Taggable;
use Pharaonic\Laravel\Tags\Support\Transactions;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Post;
use Pharaonic\Laravel\Tags\Tests\TestCase;
use RuntimeException;

/**
 * An application's tests that use RefreshDatabase run inside a transaction
 * that never commits; the events still dispatch as if it were not there.
 */
class RefreshDatabaseEventsTest extends TestCase
{
    use RefreshDatabase {
        beginDatabaseTransaction as openTestTransaction;
    }

    private const EVENTS = [TagCreated::class, TagsAttached::class, TagsDetached::class];

    /**
     * The fixture tables are created before RefreshDatabase opens its
     * transaction, as an application's migrations are.
     */
    public function beginDatabaseTransaction(): void
    {
        parent::freshDatabase();

        $this->openTestTransaction();
    }

    protected function freshDatabase(): void
    {
        // Done before the test transaction began.
    }

    /**
     * Laravel 6 opens no transaction around a test on an in-memory database,
     * so the tests take the path of a conventional one, which it opens.
     */
    protected function usingInMemoryDatabase(): bool
    {
        return false;
    }

    public function test_the_test_runs_inside_the_refresh_database_transaction(): void
    {
        $this->assertSame(1, DB::transactionLevel());
    }

    public function test_events_dispatch_without_a_transaction_of_the_test(): void
    {
        Event::fake(self::EVENTS);
        $post = Post::create();

        $post->attachTags(['a', 'b']);
        $post->detachTag('a');

        Event::assertDispatchedTimes(TagCreated::class, 2);
        Event::assertDispatchedTimes(TagsAttached::class, 1);
        Event::assertDispatchedTimes(TagsDetached::class, 1);
        $this->assertSame(1, DB::transactionLevel());
    }

    public function test_a_fresh_tracker_recognizes_the_test_transaction(): void
    {
        $post = Post::create();
        Tag::withoutTagEvents(function () use ($post): void {
            $post->attachTag('a');
        });

        $this->app->forgetInstance(Transactions::class);
        Event::fake(self::EVENTS);

        $post->detachTag('a');

        Event::assertDispatchedTimes(TagsDetached::class, 1);
    }

    public function test_events_wait_for_the_outermost_commit_of_the_test(): void
    {
        $post = Post::create();
        $levels = [];
        Event::listen(TagsAttached::class, function () use (&$levels): void {
            $levels[] = DB::transactionLevel();
        });

        DB::transaction(function () use ($post, &$levels): void {
            DB::transaction(function () use ($post): void {
                $post->attachTag('a');
            });

            $this->assertSame([], $levels, 'An inner commit must not dispatch.');
        });

        $this->assertSame([1], $levels);
    }

    public function test_a_rolled_back_transaction_of_the_test_dispatches_nothing(): void
    {
        Event::fake(self::EVENTS);
        $post = Post::create();

        try {
            DB::transaction(function () use ($post): void {
                $post->attachTag('a');

                throw new RuntimeException('roll back');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('roll back', $exception->getMessage());
        }

        $this->assertSame(0, Taggable::query()->count());
        Event::assertNotDispatched(TagsAttached::class);
        Event::assertNotDispatched(TagCreated::class);
    }
}
