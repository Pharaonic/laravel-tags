<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Tests\Feature;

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
use Pharaonic\Laravel\Tags\Tests\TestCase;
use RuntimeException;

class BulkAndEventsTest extends TestCase
{
    public function test_bulk_create_returns_the_tags_in_order_without_duplicates(): void
    {
        Tag::findOrCreate('b');

        $tags = Tag::bulkCreate(['a', 'B', 'c', 'A']);

        $this->assertSame(['a', 'b', 'c'], $tags->pluck('name')->all());
        $this->assertSame(3, Tag::query()->count());
    }

    public function test_bulk_attach_detach_and_sync_across_models_and_classes(): void
    {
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
    }

    public function test_bulk_attach_handles_more_than_one_chunk(): void
    {
        $posts = [];

        for ($i = 0; $i < 520; $i++) {
            $posts[] = Post::create();
        }

        $this->assertSame(1040, Tag::bulkAttach($posts, ['x', 'y']));
        $this->assertSame(520, Post::withAllTags(['x', 'y'])->count());
    }

    public function test_events_are_dispatched_after_the_change(): void
    {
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
    }

    public function test_events_wait_for_the_transaction_and_are_dropped_on_rollback(): void
    {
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
    }

    public function test_events_can_be_suppressed_or_turned_off(): void
    {
        Event::fake([TagsAttached::class, TagCreated::class]);
        $post = Post::create();

        Tag::withoutTagEvents(function () use ($post): void {
            $post->attachTag('a');
        });
        config(['pharaonic.tags.events' => false]);
        $post->attachTag('b');

        Event::assertNotDispatched(TagsAttached::class);
        Event::assertNotDispatched(TagCreated::class);
    }

    public function test_bulk_sync_returns_the_changes_per_class_and_key(): void
    {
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
    }
}
