<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Tests\Feature;

use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Post;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Video;
use Pharaonic\Laravel\Tags\Tests\TestCase;

class DiscoveryTest extends TestCase
{
    public function test_search_matches_names_aliases_and_slugs_exact_first(): void
    {
        Tag::findOrCreate('Laravel Nova');
        Tag::findOrCreate('Laravel');
        Tag::findOrCreate('Learn Laravel');
        Tag::findOrCreate('Vue')->addAlias('vuejs laravel');
        Tag::findOrCreate('Symfony');

        $this->assertSame(
            ['Laravel', 'Laravel Nova', 'Learn Laravel', 'Vue'],
            Tag::query()->search('LARAVEL')->pluck('name')->all()
        );
        $this->assertSame(['Laravel Nova'], Tag::query()->search('laravel-nova')->pluck('name')->all());
    }

    public function test_search_escapes_wildcards_and_ignores_empty_terms(): void
    {
        Tag::findOrCreate('100% pure');
        Tag::findOrCreate('1000 pure');
        Tag::findOrCreate('snake_case');
        Tag::findOrCreate('snakescase');

        $this->assertSame(['100% pure'], Tag::query()->search('100%')->pluck('name')->all());
        $this->assertSame(['snake_case'], Tag::query()->search('e_c')->pluck('name')->all());
        $this->assertSame([], Tag::query()->search('   ')->pluck('name')->all());
    }

    public function test_search_in_a_type(): void
    {
        Tag::findOrCreate('php');
        Tag::findOrCreate('php', 'language');

        $this->assertSame(['language'], Tag::query()->search('php', 'language')->pluck('type')->all());
        $this->assertSame([null], Tag::query()->search('php', null)->pluck('type')->all());
        $this->assertCount(2, Tag::query()->search('php')->get());
    }

    public function test_suggestions_start_with_the_term_exact_first_then_most_used(): void
    {
        $post = Post::create();
        $other = Post::create();
        Tag::findOrCreate('lara');
        $post->attachTags(['laravel', 'larastan']);
        $other->attachTags(['laravel']);
        Tag::findOrCreate('elara');

        $this->assertSame(['lara', 'laravel', 'larastan'], Tag::suggest('Lara')->pluck('name')->all());
        $this->assertSame(['lara', 'laravel'], Tag::suggest('lara', 2)->pluck('name')->all());
        $this->assertSame([], Tag::suggest('lara', 0)->all());
        $this->assertSame([], Tag::suggest('')->all());
    }

    public function test_related_tags_count_shared_models(): void
    {
        $one = Post::create();
        $two = Post::create();
        $three = Post::create();
        $one->attachTags(['php', 'laravel', 'pest']);
        $two->attachTags(['php', 'laravel']);
        $three->attachTags(['php', 'symfony']);
        Video::create()->attachTags(['php', 'symfony']);

        $php = Tag::findByName('php');
        $this->assertNotNull($php);
        $related = $php->related()->get();

        $this->assertSame(['laravel', 'symfony', 'pest'], $related->pluck('name')->all());
        $this->assertSame([2, 2, 1], $related->pluck('cooccurrences')->map(function ($count): int {
            return (int) $count;
        })->all());
        $this->assertSame(['laravel', 'pest', 'symfony'], $php->related(Post::class)->pluck('name')->all());
        $this->assertSame(['symfony'], $php->related(Video::class)->pluck('name')->all());
    }

    public function test_related_models_share_the_most_tags(): void
    {
        $post = Post::create(['title' => 'source']);
        $close = Post::create(['title' => 'close']);
        $far = Post::create(['title' => 'far']);
        $big = Post::create(['title' => 'big']);
        Post::create(['title' => 'none']);
        $post->attachTags(['a', 'b', 'c']);
        $close->attachTags(['a', 'b']);
        $far->attachTags(['c']);
        $big->attachTags(['a', 'b', 'c', 'd', 'e', 'f']);

        $this->assertSame(['big', 'close', 'far'], $post->relatedModels()->pluck('title')->all());

        $similar = $post->relatedModels(Tag::ANY_TYPE, true)->get();

        $this->assertSame(['close', 'big', 'far'], $similar->pluck('title')->all());
        $this->assertEqualsWithDelta(2 / 3, (float) $similar[0]->getAttribute('similarity'), 0.0001);
        $this->assertEqualsWithDelta(0.5, (float) $similar[1]->getAttribute('similarity'), 0.0001);
        $this->assertSame(3, (int) $similar[1]->getAttribute('shared_tags_count'));
    }

    public function test_related_models_in_a_type(): void
    {
        $post = Post::create(['title' => 'source']);
        $other = Post::create(['title' => 'other']);
        $post->attachTags(['a']);
        $post->attachTags(['x'], 'topic');
        $other->attachTags(['a']);

        $this->assertSame(['other'], $post->relatedModels()->pluck('title')->all());
        $this->assertSame([], $post->relatedModels('topic')->pluck('title')->all());
    }

    public function test_search_matches_slugs_with_the_configured_separator(): void
    {
        config(['pharaonic.tags.slug.separator' => '_']);
        $tag = Tag::findOrCreate('Laravel Tips');
        $this->assertSame('laravel_tips', $tag->slug);
        $tag->addAlias('unrelated');
        // Only the slug matches "laravel_tips"; the name has a space.
        $tag->rename('Other Name');

        $this->assertSame(['Other Name'], Tag::search('laravel tips')->pluck('name')->all());
    }
}
