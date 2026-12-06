<?php

declare(strict_types=1);

use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Tests\Concerns\UsesUlidTagKeys;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Post;

uses(UsesUlidTagKeys::class);

test('tags get sortable ulid keys', function () {
    $first = Tag::findOrCreate('a');
    $second = Tag::findOrCreate('b');
    $post = Post::create();
    $post->attachTags([$second, $first]);

    $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', (string) $first->getKey());
    $this->assertLessThan(0, strcmp((string) $first->getKey(), (string) $second->getKey()));
    $this->assertSame(['b', 'a'], $post->fresh()->tags->pluck('name')->all());
    $this->assertSame(['a'], $second->related()->pluck('name')->all());
});
