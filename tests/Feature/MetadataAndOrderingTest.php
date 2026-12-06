<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Tests\Feature;

use InvalidArgumentException;
use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Post;
use Pharaonic\Laravel\Tags\Tests\TestCase;

class MetadataAndOrderingTest extends TestCase
{
    public function test_tagging_metadata_is_stored_on_the_pivot(): void
    {
        $post = Post::create();

        $post->attachTag('php', null, ['weight' => 3, 'source' => 'editor']);

        $pivot = $post->fresh()->tags[0]->pivot;
        $this->assertSame(['source' => 'editor', 'weight' => 3], $pivot->metadata);
        $this->assertNull($post->attachTag('js')->pivot);
    }

    public function test_metadata_given_again_replaces_it_and_sync_reports_the_update(): void
    {
        $post = Post::create();
        $post->attachTags(['a', 'b'], null, ['v' => 1]);

        $post->attachTag('a', null, ['v' => 2]);
        $result = $post->syncTags(['a', 'b'], Tag::ANY_TYPE, ['v' => 2]);
        $again = $post->syncTags(['a', 'b'], Tag::ANY_TYPE, ['v' => 2]);

        $this->assertSame(['b'], $result['updated']->pluck('name')->all());
        $this->assertCount(0, $again['updated']);
        $this->assertSame([['v' => 2], ['v' => 2]], $post->fresh()->tags->pluck('pivot.metadata')->all());
    }

    public function test_attaching_without_metadata_keeps_the_stored_metadata(): void
    {
        $post = Post::create();
        $post->attachTag('a', null, ['v' => 1]);

        $post->attachTag('a');

        $this->assertSame(['v' => 1], $post->fresh()->tags[0]->pivot->metadata);
    }

    public function test_metadata_that_is_not_json_encodable_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Post::create()->attachTag('a', null, ['bad' => NAN]);
    }

    public function test_a_model_keeps_the_order_tags_were_attached_in(): void
    {
        $post = Post::create();

        $post->attachTags(['c', 'a']);
        $post->attachTag('b');

        $this->assertSame(['c', 'a', 'b'], $post->tags->pluck('name')->all());
        $this->assertSame([1, 2, 3], $post->fresh()->tags->pluck('pivot.position')->all());
    }

    public function test_reorder_tags_puts_the_given_tags_first(): void
    {
        $post = Post::create();
        $post->attachTags(['a', 'b', 'c', 'd']);

        $post->reorderTags(['c', 'a']);

        $this->assertSame(['c', 'a', 'b', 'd'], $post->fresh()->tags->pluck('name')->all());
    }

    public function test_sync_keeps_the_order_of_the_kept_tags_and_appends_new_ones(): void
    {
        $post = Post::create();
        $post->attachTags(['a', 'b', 'c']);

        $post->syncTags(['d', 'c', 'a']);

        $this->assertSame(['a', 'c', 'd'], $post->fresh()->tags->pluck('name')->all());
    }

    public function test_the_global_order_of_tags(): void
    {
        $b = Tag::findOrCreate('b');
        $a = Tag::findOrCreate('a');
        $c = Tag::findOrCreate('c');

        $this->assertSame(['a', 'b', 'c'], Tag::query()->ordered()->pluck('name')->all());

        Tag::reorder([$c, (int) $b->getKey()]);

        $this->assertSame(['a', 'c', 'b'], Tag::query()->ordered()->pluck('name')->all());
        $this->assertSame(0, $a->fresh()->position);
    }

    public function test_reorder_refuses_names(): void
    {
        Tag::findOrCreate('a');

        $this->expectException(InvalidArgumentException::class);

        Tag::reorder(['a']);
    }

    public function test_tag_metadata_is_an_array_cast(): void
    {
        $tag = Tag::query()->create(['name' => 'php', 'metadata' => ['color' => 'blue']]);

        $this->assertSame(['color' => 'blue'], $tag->fresh()->metadata);
    }
}
