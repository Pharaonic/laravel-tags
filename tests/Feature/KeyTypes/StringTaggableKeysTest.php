<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Tests\Feature\KeyTypes;

use Illuminate\Support\Facades\Artisan;
use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Models\Taggable;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Post;
use Pharaonic\Laravel\Tags\Tests\Fixtures\UuidPost;
use Pharaonic\Laravel\Tags\Tests\TestCase;

/**
 * One taggables table for integer and UUID models: the "string" key type.
 */
class StringTaggableKeysTest extends TestCase
{
    protected function configure($config): void
    {
        $config->set('pharaonic.tags.key_type', 'string');
    }

    public function test_integer_and_uuid_models_share_the_table(): void
    {
        $post = Post::create(['title' => 'int']);
        $uuid = UuidPost::create(['title' => 'uuid']);
        $other = UuidPost::create(['title' => 'other']);

        $post->attachTags(['a', 'b']);
        $uuid->attachTags(['a', 'b']);
        $other->attachTags(['b']);

        $this->assertSame(['a', 'b'], $uuid->fresh()->tags->pluck('name')->all());
        $this->assertSame(['uuid'], UuidPost::withAllTags(['a', 'b'])->pluck('title')->all());
        $this->assertSame(['int'], Post::withAnyTags(['a'])->pluck('title')->all());
        $this->assertSame(['other'], $uuid->relatedModels()->pluck('title')->all());
        $this->assertSame([['a', 'b'], ['b']], UuidPost::with('tags')->orderBy('title')->get()->map(function (UuidPost $model): array {
            return $model->tags->pluck('name')->all();
        })->reverse()->values()->all());

        $tag = Tag::findByName('a');
        $this->assertNotNull($tag);
        $this->assertSame(['uuid'], $tag->models(UuidPost::class)->pluck('title')->all());
        $this->assertSame(1, (int) UuidPost::query()->withTagsCount()->where('title', 'other')->value('tags_count'));
    }

    public function test_prune_finds_orphans_of_every_key_type(): void
    {
        $post = Post::create();
        $uuid = UuidPost::create();
        $gone = UuidPost::create();
        $post->attachTag('a');
        $uuid->attachTag('a');
        $gone->attachTag('a');
        UuidPost::query()->whereKey($gone->getKey())->delete();

        $this->assertSame(0, Artisan::call('tags:prune', ['--orphans' => true, '--apply' => true]));
        $this->assertSame(2, Taggable::query()->count());
    }
}
