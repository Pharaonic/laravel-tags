<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Tests\Feature\KeyTypes;

use InvalidArgumentException;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Post;
use Pharaonic\Laravel\Tags\Tests\Fixtures\UuidPost;
use Pharaonic\Laravel\Tags\Tests\TestCase;

class UuidTaggableKeysTest extends TestCase
{
    protected function configure($config): void
    {
        $config->set('pharaonic.tags.key_type', 'uuid');
    }

    public function test_uuid_models_are_tagged(): void
    {
        $post = UuidPost::create();

        $post->attachTags(['a']);

        $this->assertSame(['a'], $post->fresh()->tags->pluck('name')->all());
        $this->assertSame(1, UuidPost::withAnyTags('a')->count());
    }

    public function test_a_model_whose_key_does_not_fit_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Post::create()->attachTag('a');
    }
}
