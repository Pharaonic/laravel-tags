<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\Tags\Events\TagCreated;
use Pharaonic\Laravel\Tags\Events\TagsAttached;
use Pharaonic\Laravel\Tags\Events\TagsDetached;
use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Models\Taggable;
use Pharaonic\Laravel\Tags\Support\Transactions;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Post;

// An application's tests that use RefreshDatabase run inside a transaction
// that never commits; the events still dispatch as if it were not there.

const TAG_REFRESH_EVENTS = [TagCreated::class, TagsAttached::class, TagsDetached::class];

test('the test runs inside the refresh database transaction', function () {
    $this->assertSame(1, DB::transactionLevel());
});

test('events dispatch without a transaction of the test', function () {
    Event::fake(TAG_REFRESH_EVENTS);
    $post = Post::create();

    $post->attachTags(['a', 'b']);
    $post->detachTag('a');

    Event::assertDispatchedTimes(TagCreated::class, 2);
    Event::assertDispatchedTimes(TagsAttached::class, 1);
    Event::assertDispatchedTimes(TagsDetached::class, 1);
    $this->assertSame(1, DB::transactionLevel());
});

test('a fresh tracker recognizes the test transaction', function () {
    $post = Post::create();
    Tag::withoutTagEvents(function () use ($post): void {
        $post->attachTag('a');
    });

    $this->app->forgetInstance(Transactions::class);
    Event::fake(TAG_REFRESH_EVENTS);

    $post->detachTag('a');

    Event::assertDispatchedTimes(TagsDetached::class, 1);
});

test('events wait for the outermost commit of the test', function () {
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
});

test('a rolled back transaction of the test dispatches nothing', function () {
    Event::fake(TAG_REFRESH_EVENTS);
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
});
