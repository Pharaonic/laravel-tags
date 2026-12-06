<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Tests\Feature;

use Illuminate\Container\Container;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Facade;
use Pharaonic\Laravel\Tags\Events\TagsAttached;
use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Support\Transactions;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Post;
use Pharaonic\Laravel\Tags\Tests\TestCase;
use RuntimeException;

class EventTimingTest extends TestCase
{
    public function test_an_inner_commit_followed_by_an_outer_rollback_dispatches_nothing(): void
    {
        Event::fake([TagsAttached::class]);
        $post = Post::create();

        try {
            DB::transaction(function () use ($post): void {
                DB::transaction(function () use ($post): void {
                    $post->attachTag('a');
                });

                throw new RuntimeException('outer');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('outer', $exception->getMessage());
        }

        Event::assertNotDispatched(TagsAttached::class);
        $this->assertSame([], $post->fresh()->tags->all());
    }

    public function test_suppression_scopes_nest(): void
    {
        Event::fake([TagsAttached::class]);
        $post = Post::create();

        Tag::withoutTagEvents(function () use ($post): void {
            Tag::withoutTagEvents(function () use ($post): void {
                $post->attachTag('a');
            });

            // Still inside the outer scope.
            $post->attachTag('b');
        });
        $post->attachTag('c');

        Event::assertDispatchedTimes(TagsAttached::class, 1);
        Event::assertDispatched(TagsAttached::class, function (TagsAttached $event): bool {
            return $event->tags->pluck('name')->all() === ['c'];
        });
    }

    public function test_an_exception_inside_the_scope_restores_dispatch(): void
    {
        Event::fake([TagsAttached::class]);
        $post = Post::create();

        try {
            Tag::withoutTagEvents(function (): void {
                throw new RuntimeException('inside');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('inside', $exception->getMessage());
        }

        $post->attachTag('a');

        Event::assertDispatchedTimes(TagsAttached::class, 1);
    }

    public function test_a_change_made_in_the_scope_stays_silent_when_its_transaction_commits_later(): void
    {
        Event::fake([TagsAttached::class]);
        $post = Post::create();

        DB::transaction(function () use ($post): void {
            Tag::withoutTagEvents(function () use ($post): void {
                $post->attachTag('a');
            });
            $post->attachTag('b');
        });

        Event::assertDispatchedTimes(TagsAttached::class, 1);
        Event::assertDispatched(TagsAttached::class, function (TagsAttached $event): bool {
            return $event->tags->pluck('name')->all() === ['b'];
        });
    }

    public function test_consecutive_operations_do_not_see_each_others_state(): void
    {
        Event::fake([TagsAttached::class]);
        $post = Post::create();

        // A first operation fails inside a suppressed scope and a rolled-back transaction.
        try {
            DB::transaction(function () use ($post): void {
                Tag::withoutTagEvents(function () use ($post): void {
                    $post->attachTag('lost');

                    throw new RuntimeException('first');
                });
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('first', $exception->getMessage());
        }

        // The next one runs as if nothing happened before it.
        DB::transaction(function () use ($post): void {
            $post->attachTag('kept');
            Event::assertNotDispatched(TagsAttached::class);
        });

        Event::assertDispatchedTimes(TagsAttached::class, 1);
        $this->assertSame(['kept'], $post->fresh()->tags->pluck('name')->all());
    }

    public function test_events_wait_for_the_commit_in_a_per_request_application_copy(): void
    {
        // Octane serves each request from a copy of the booted application and
        // makes it the current container. The tracker is resolved for the first
        // time inside that copy.
        $this->app->forgetInstance(Transactions::class);
        $sandbox = clone $this->app;
        Container::setInstance($sandbox);
        Facade::clearResolvedInstances();
        Facade::setFacadeApplication($sandbox);

        try {
            Event::fake([TagsAttached::class]);
            $post = Post::create();

            DB::transaction(function () use ($post): void {
                $post->attachTag('a');
                Event::assertNotDispatched(TagsAttached::class);
            });

            Event::assertDispatchedTimes(TagsAttached::class, 1);
        } finally {
            Container::setInstance($this->app);
            Facade::clearResolvedInstances();
            Facade::setFacadeApplication($this->app);
        }
    }
}
