<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\Tags\Events\TagCreated;
use Pharaonic\Laravel\Tags\Events\TagDeleted;
use Pharaonic\Laravel\Tags\Events\TagRenamed;
use Pharaonic\Laravel\Tags\Events\TagsAttached;
use Pharaonic\Laravel\Tags\Events\TagsDetached;
use Pharaonic\Laravel\Tags\Events\TagsSynced;
use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Models\Taggable;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Post;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Video;

test('bulk create returns the tags in order without duplicates', function () {
    Tag::findOrCreate('b');

    $tags = Tag::bulkCreate(['a', 'B', 'c', 'A']);

    $this->assertSame(['a', 'b', 'c'], $tags->pluck('name')->all());
    $this->assertSame(3, Tag::query()->count());
});

test('bulk attach detach and sync across models and classes', function () {
    $posts = collect(range(1, 3))->map(function (): Post {
        return Post::create();
    });
    $video = Video::create();
    $posts[0]->attachTag('a');

    $this->assertSame(7, Tag::bulkAttach($posts->all() + [3 => $video], ['a', 'b']));
    $this->assertSame(8, Taggable::query()->count());

    $this->assertSame(4, Tag::bulkDetach($posts->all() + [3 => $video], ['a']));

    $result = Tag::bulkSync($posts->all(), ['c']);

    $this->assertSame(['attached' => 3, 'detached' => 3, 'updated' => 0], [
        'attached' => $result['attached'],
        'detached' => $result['detached'],
        'updated' => $result['updated'],
    ]);
    $this->assertSame(['b'], $video->fresh()->tags->pluck('name')->all());
});

test('bulk attach handles more than one chunk', function () {
    $posts = [];

    for ($i = 0; $i < 520; $i++) {
        $posts[] = Post::create();
    }

    $this->assertSame(1040, Tag::bulkAttach($posts, ['x', 'y']));
    $this->assertSame(520, Post::withAllTags(['x', 'y'])->count());
});

test('events are dispatched after the change', function () {
    Event::fake();
    $post = Post::create();

    $post->attachTags(['a', 'b']);
    $post->attachTags(['a']);
    $post->detachTag('b');
    $post->syncTags(['c']);
    $tag = Tag::findOrCreate('c');
    $tag->rename('C2');
    Tag::findOrCreate('a')->delete();

    Event::assertDispatched(TagCreated::class, 3);
    Event::assertDispatched(TagsAttached::class, function (TagsAttached $event): bool {
        return $event->tags->pluck('name')->all() === ['a', 'b'];
    });
    Event::assertDispatchedTimes(TagsAttached::class, 1);
    Event::assertDispatchedTimes(TagsDetached::class, 1);
    Event::assertDispatchedTimes(TagsSynced::class, 1);
    Event::assertDispatched(TagRenamed::class, function (TagRenamed $event): bool {
        return $event->previousName === 'c' && $event->tag->name === 'C2';
    });
    Event::assertDispatchedTimes(TagDeleted::class, 1);
});

test('events wait for the transaction and are dropped on rollback', function () {
    Event::fake([TagsAttached::class, TagCreated::class]);
    $post = Post::create();

    DB::transaction(function () use ($post): void {
        $post->attachTag('kept');
        Event::assertNotDispatched(TagsAttached::class);
    });
    Event::assertDispatchedTimes(TagsAttached::class, 1);

    try {
        DB::transaction(function () use ($post): void {
            $post->attachTag('lost');

            throw new RuntimeException('rollback');
        });
    } catch (RuntimeException $exception) {
        $this->assertSame('rollback', $exception->getMessage());
    }

    Event::assertDispatchedTimes(TagsAttached::class, 1);
    Event::assertDispatchedTimes(TagCreated::class, 1);
    $this->assertNull(Tag::findByName('lost'));
    $this->assertSame(['kept'], $post->fresh()->tags->pluck('name')->all());
});

test('events can be suppressed or turned off', function () {
    Event::fake([TagsAttached::class, TagCreated::class]);
    $post = Post::create();

    Tag::withoutTagEvents(function () use ($post): void {
        $post->attachTag('a');
    });
    config(['pharaonic.tags.events' => false]);
    $post->attachTag('b');

    Event::assertNotDispatched(TagsAttached::class);
    Event::assertNotDispatched(TagCreated::class);
});

test('bulk sync returns the changes per class and key', function () {
    $post = Post::create();
    $video = Video::create();
    $this->assertSame((string) $post->getKey(), (string) $video->getKey());
    $post->attachTag('old');

    $result = Tag::bulkSync([$post, $video], ['new']);

    $postChanges = $result['changes'][$post->getMorphClass()][(string) $post->getKey()];
    $videoChanges = $result['changes'][$video->getMorphClass()][(string) $video->getKey()];
    $this->assertSame(['new'], $postChanges['attached']->pluck('name')->all());
    $this->assertSame(['old'], $postChanges['detached']->pluck('name')->all());
    $this->assertSame(['new'], $videoChanges['attached']->pluck('name')->all());
    $this->assertSame([], $videoChanges['detached']->all());
    $this->assertSame(['attached' => 2, 'detached' => 1, 'updated' => 0], [
        'attached' => $result['attached'],
        'detached' => $result['detached'],
        'updated' => $result['updated'],
    ]);
});
