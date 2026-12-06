<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Tests\Feature;

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Tests\Fixtures\CustomTag;
use Pharaonic\Laravel\Tags\Tests\Fixtures\HashtagNormalizer;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Post;
use Pharaonic\Laravel\Tags\Tests\TestCase;

class CustomizationTest extends TestCase
{
    protected function configure($config): void
    {
        $config->set('pharaonic.tags.models.tag', CustomTag::class);
        $config->set('pharaonic.tags.tables', ['tags' => 'labels', 'tag_names' => 'label_names', 'taggables' => 'labelables']);
        $config->set('pharaonic.tags.normalizer', HashtagNormalizer::class);
    }

    public function test_the_configured_tables_models_and_normalizer_are_used(): void
    {
        $post = Post::create();

        $tag = $post->attachTag('#Laravel');

        $this->assertInstanceOf(CustomTag::class, $tag);
        $this->assertInstanceOf(CustomTag::class, $post->fresh()->tags[0]);
        $this->assertSame('#Laravel', $tag->label());
        $this->assertTrue(Schema::hasTable('labels'));
        $this->assertFalse(Schema::hasTable('tags'));
        $this->assertSame(1, DB::table('labelables')->count());
        $this->assertTrue($tag->is(Tag::findByName('laravel')));
        $this->assertSame(1, Post::withAnyTags('#LARAVEL')->count());
    }

    public function test_morph_map_aliases_are_stored(): void
    {
        Relation::morphMap(['post' => Post::class]);
        $post = Post::create();

        $post->attachTag('a');

        $this->assertSame('post', DB::table('labelables')->value('taggable_type'));
        $this->assertSame(['a'], $post->fresh()->tags->pluck('name')->all());
        $this->assertSame(1, Post::withAnyTags('a')->count());
    }
}
