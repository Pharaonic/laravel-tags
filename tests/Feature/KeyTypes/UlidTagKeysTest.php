<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Tests\Feature\KeyTypes;

use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Post;
use Pharaonic\Laravel\Tags\Tests\TestCase;

class UlidTagKeysTest extends TestCase
{
    protected function configure($config): void
    {
        $config->set('pharaonic.tags.tag_key_type', 'ulid');
    }

    public function test_tags_get_sortable_ulid_keys(): void
    {
        $first = Tag::findOrCreate('a');
        $second = Tag::findOrCreate('b');
        $post = Post::create();
        $post->attachTags([$second, $first]);

        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', (string) $first->getKey());
        $this->assertLessThan(0, strcmp((string) $first->getKey(), (string) $second->getKey()));
        $this->assertSame(['b', 'a'], $post->fresh()->tags->pluck('name')->all());
        $this->assertSame(['a'], $second->related()->pluck('name')->all());
    }
}
