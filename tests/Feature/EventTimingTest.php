<?php

declare(strict_types=1);

use Illuminate\Container\Container;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Facade;
use Pharaonic\Laravel\Tags\Events\TagsAttached;
use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Support\Transactions;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Post;

test('an inner commit followed by an outer rollback dispatches nothing', function () {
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
});

test('suppression scopes nest', function () {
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
});

test('an exception inside the scope restores dispatch', function () {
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
});

test('a change made in the scope stays silent when its transaction commits later', function () {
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
});

test('consecutive operations do not see each others state', function () {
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
});

test('events wait for the commit in a per request application copy', function () {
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
});
