<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Tests\Feature\KeyTypes;

use InvalidArgumentException;
use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Post;
use Pharaonic\Laravel\Tags\Tests\TestCase;

class UuidTagKeysTest extends TestCase
{
    protected function configure($config): void
    {
        $config->set('pharaonic.tags.tag_key_type', 'uuid');
    }

    public function test_tags_get_uuid_keys_and_work_as_usual(): void
    {
        $post = Post::create();

        $tags = $post->attachTags(['a', 'b']);
        $tags[0]->mergeInto($tags[1], true);

        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', (string) $tags[1]->getKey());
        $this->assertSame(['b'], $post->fresh()->tags->pluck('name')->all());
        $this->assertTrue($post->hasTag($tags[1]));
        $this->assertSame(1, Post::withAllTags([$tags[1], 'a'])->count());
    }

    public function test_integer_keys_are_refused_and_strings_stay_names(): void
    {
        $post = Post::create();
        $tag = Tag::findOrCreate('a');

        $this->assertSame((string) $tag->getKey(), $post->attachTag((string) $tag->getKey())->name);

        $this->expectException(InvalidArgumentException::class);

        $post->attachTag(1);
    }
}
