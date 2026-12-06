<?php

declare(strict_types=1);

use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Post;

test('tagging metadata is stored on the pivot', function () {
    $post = Post::create();

    $post->attachTag('php', null, ['weight' => 3, 'source' => 'editor']);

    $pivot = $post->fresh()->tags[0]->pivot;
    $this->assertSame(['source' => 'editor', 'weight' => 3], $pivot->metadata);
    $this->assertNull($post->attachTag('js')->pivot);
});

test('metadata given again replaces it and sync reports the update', function () {
    $post = Post::create();
    $post->attachTags(['a', 'b'], null, ['v' => 1]);

    $post->attachTag('a', null, ['v' => 2]);
    $result = $post->syncTags(['a', 'b'], Tag::ANY_TYPE, ['v' => 2]);
    $again = $post->syncTags(['a', 'b'], Tag::ANY_TYPE, ['v' => 2]);

    $this->assertSame(['b'], $result['updated']->pluck('name')->all());
    $this->assertCount(0, $again['updated']);
    $this->assertSame([['v' => 2], ['v' => 2]], $post->fresh()->tags->pluck('pivot.metadata')->all());
});

test('attaching without metadata keeps the stored metadata', function () {
    $post = Post::create();
    $post->attachTag('a', null, ['v' => 1]);

    $post->attachTag('a');

    $this->assertSame(['v' => 1], $post->fresh()->tags[0]->pivot->metadata);
});

test('metadata that is not json encodable is refused', function () {
    $this->expectException(InvalidArgumentException::class);

    Post::create()->attachTag('a', null, ['bad' => NAN]);
});

test('a model keeps the order tags were attached in', function () {
    $post = Post::create();

    $post->attachTags(['c', 'a']);
    $post->attachTag('b');

    $this->assertSame(['c', 'a', 'b'], $post->tags->pluck('name')->all());
    $this->assertSame([1, 2, 3], $post->fresh()->tags->pluck('pivot.position')->all());
});

test('reorder tags puts the given tags first', function () {
    $post = Post::create();
    $post->attachTags(['a', 'b', 'c', 'd']);

    $post->reorderTags(['c', 'a']);

    $this->assertSame(['c', 'a', 'b', 'd'], $post->fresh()->tags->pluck('name')->all());
});

test('sync keeps the order of the kept tags and appends new ones', function () {
    $post = Post::create();
    $post->attachTags(['a', 'b', 'c']);

    $post->syncTags(['d', 'c', 'a']);

    $this->assertSame(['a', 'c', 'd'], $post->fresh()->tags->pluck('name')->all());
});

test('the global order of tags', function () {
    $b = Tag::findOrCreate('b');
    $a = Tag::findOrCreate('a');
    $c = Tag::findOrCreate('c');

    $this->assertSame(['a', 'b', 'c'], Tag::query()->ordered()->pluck('name')->all());

    Tag::reorder([$c, (int) $b->getKey()]);

    $this->assertSame(['a', 'c', 'b'], Tag::query()->ordered()->pluck('name')->all());
    $this->assertSame(0, $a->fresh()->position);
});

test('reorder refuses names', function () {
    Tag::findOrCreate('a');

    $this->expectException(InvalidArgumentException::class);

    Tag::reorder(['a']);
});

test('tag metadata is an array cast', function () {
    $tag = Tag::query()->create(['name' => 'php', 'metadata' => ['color' => 'blue']]);

    $this->assertSame(['color' => 'blue'], $tag->fresh()->metadata);
});
