<?php

declare(strict_types=1);

use Pharaonic\Laravel\Tags\Tests\Concerns\UsesUuidTaggableKeys;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Post;
use Pharaonic\Laravel\Tags\Tests\Fixtures\UuidPost;

uses(UsesUuidTaggableKeys::class);

test('uuid models are tagged', function () {
    $post = UuidPost::create();

    $post->attachTags(['a']);

    $this->assertSame(['a'], $post->fresh()->tags->pluck('name')->all());
    $this->assertSame(1, UuidPost::withAnyTags('a')->count());
});

test('a model whose key does not fit is refused', function () {
    $this->expectException(InvalidArgumentException::class);

    Post::create()->attachTag('a');
});
