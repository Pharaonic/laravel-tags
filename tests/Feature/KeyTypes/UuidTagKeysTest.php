<?php

declare(strict_types=1);

use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Tests\Concerns\UsesUuidTagKeys;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Post;

uses(UsesUuidTagKeys::class);

test('tags get uuid keys and work as usual', function () {
    $post = Post::create();

    $tags = $post->attachTags(['a', 'b']);
    $tags[0]->mergeInto($tags[1], true);

    $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', (string) $tags[1]->getKey());
    $this->assertSame(['b'], $post->fresh()->tags->pluck('name')->all());
    $this->assertTrue($post->hasTag($tags[1]));
    $this->assertSame(1, Post::withAllTags([$tags[1], 'a'])->count());
});

test('integer keys are refused and strings stay names', function () {
    $post = Post::create();
    $tag = Tag::findOrCreate('a');

    $this->assertSame((string) $tag->getKey(), $post->attachTag((string) $tag->getKey())->name);

    $this->expectException(InvalidArgumentException::class);

    $post->attachTag(1);
});
