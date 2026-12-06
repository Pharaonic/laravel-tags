<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Tests\Feature;

use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Post;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Video;
use Pharaonic\Laravel\Tags\Tests\TestCase;

class QueryScopesTest extends TestCase
{
    /** @var array<string, Post> */
    private array $posts;

    protected function setUp(): void
    {
        parent::setUp();

        $this->posts = [
            'php' => Post::create(['title' => 'php']),
            'both' => Post::create(['title' => 'both']),
            'js' => Post::create(['title' => 'js']),
            'none' => Post::create(['title' => 'none']),
        ];

        $this->posts['php']->attachTags(['PHP']);
        $this->posts['both']->attachTags(['php', 'JS']);
        $this->posts['js']->attachTags(['js']);
        $this->posts['js']->attachTags(['php'], 'language');

        // Another model class with the same tags and the same keys.
        Video::create()->attachTags(['php', 'js']);
    }

    public function test_with_any_tags(): void
    {
        $this->assertSame(['php', 'both', 'js'], $this->titles(Post::withAnyTags(['php'])));
        $this->assertSame(['php', 'both'], $this->titles(Post::withAnyTags(['php'], null)));
        $this->assertSame(['js'], $this->titles(Post::withAnyTags('php', 'language')));
        $this->assertSame([], $this->titles(Post::withAnyTags(['unknown'])));
        $this->assertSame([], $this->titles(Post::withAnyTags([])));
    }

    public function test_with_all_tags(): void
    {
        $this->assertSame(['both', 'js'], $this->titles(Post::withAllTags(['php', 'js'])));
        $this->assertSame(['both'], $this->titles(Post::withAllTags(['php', 'js'], null)));
        $this->assertSame([], $this->titles(Post::withAllTags(['php', 'unknown'])));
    }

    public function test_without_tags(): void
    {
        $this->assertSame(['none'], $this->titles(Post::withoutTags(['php'])));
        $this->assertSame(['js', 'none'], $this->titles(Post::withoutTags(['php'], null)));
        $this->assertSame(['php', 'both', 'js', 'none'], $this->titles(Post::withoutTags(['unknown'])));
    }

    public function test_without_any_tags(): void
    {
        $this->assertSame(['none'], $this->titles(Post::withoutAnyTags()));
        $this->assertSame(['php', 'both', 'none'], $this->titles(Post::withoutAnyTags('language')));
    }

    public function test_with_tags_count(): void
    {
        $counts = Post::query()->withTagsCount()->orderBy('id')->pluck('tags_count')->map(function ($count): int {
            return (int) $count;
        })->all();

        $this->assertSame([1, 2, 2, 0], $counts);
        $this->assertSame([0, 0, 1, 0], Post::query()->withTagsCount('language')->orderBy('id')->pluck('tags_count')->map(function ($count): int {
            return (int) $count;
        })->all());
    }

    public function test_scopes_compose_with_tag_models_and_keys(): void
    {
        $php = Tag::findByName('php');
        $this->assertNotNull($php);

        $this->assertSame(['php', 'both'], $this->titles(Post::withAnyTags($php)));
        $this->assertSame(['php', 'both'], $this->titles(Post::withAnyTags((int) $php->getKey())));
        $this->assertSame(['both'], $this->titles(Post::withAllTags([$php, 'js'])->where('title', '!=', 'js')));
    }

    public function test_eager_loading_tags(): void
    {
        $posts = Post::with('tags')->orderBy('id')->get();

        $this->assertSame([['PHP'], ['PHP', 'JS'], ['JS', 'php'], []], $posts->map(function (Post $post): array {
            return $post->tags->pluck('name')->all();
        })->all());
    }

    public function test_tags_know_their_models(): void
    {
        $php = Tag::findByName('php');
        $this->assertNotNull($php);

        $this->assertSame(['php', 'both'], $php->models(Post::class)->orderBy('posts.id')->pluck('title')->all());
        $this->assertCount(1, $php->models(Video::class)->get());
    }

    public function test_popular_and_unused_tags(): void
    {
        Tag::findOrCreate('lonely');

        $this->assertSame(['JS', 'PHP', 'php'], Tag::query()->popular()->limit(3)->pluck('name')->all());
        $this->assertSame(['lonely'], Tag::query()->unused()->pluck('name')->all());
        $this->assertSame(['php'], Tag::query()->ofType('language')->pluck('name')->all());
        $this->assertCount(3, Tag::query()->ofType(null)->get());
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return list<string>
     */
    private function titles($query): array
    {
        return array_values($query->orderBy('posts.id')->pluck('title')->map(function ($title): string {
            return (string) $title;
        })->all());
    }
}
