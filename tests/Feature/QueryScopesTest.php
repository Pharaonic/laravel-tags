<?php

declare(strict_types=1);

use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Post;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Video;

/**
 * @param  \Illuminate\Database\Eloquent\Builder  $query
 * @return list<string>
 */
function tagTitles($query): array
{
    return array_values($query->orderBy('posts.id')->pluck('title')->map(function ($title): string {
        return (string) $title;
    })->all());
}

beforeEach(function () {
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
});

test('with any tags', function () {
    $this->assertSame(['php', 'both', 'js'], tagTitles(Post::withAnyTags(['php'])));
    $this->assertSame(['php', 'both'], tagTitles(Post::withAnyTags(['php'], null)));
    $this->assertSame(['js'], tagTitles(Post::withAnyTags('php', 'language')));
    $this->assertSame([], tagTitles(Post::withAnyTags(['unknown'])));
    $this->assertSame([], tagTitles(Post::withAnyTags([])));
});

test('with all tags', function () {
    $this->assertSame(['both', 'js'], tagTitles(Post::withAllTags(['php', 'js'])));
    $this->assertSame(['both'], tagTitles(Post::withAllTags(['php', 'js'], null)));
    $this->assertSame([], tagTitles(Post::withAllTags(['php', 'unknown'])));
});

test('without tags', function () {
    $this->assertSame(['none'], tagTitles(Post::withoutTags(['php'])));
    $this->assertSame(['js', 'none'], tagTitles(Post::withoutTags(['php'], null)));
    $this->assertSame(['php', 'both', 'js', 'none'], tagTitles(Post::withoutTags(['unknown'])));
});

test('without any tags', function () {
    $this->assertSame(['none'], tagTitles(Post::withoutAnyTags()));
    $this->assertSame(['php', 'both', 'none'], tagTitles(Post::withoutAnyTags('language')));
});

test('with tags count', function () {
    $counts = Post::query()->withTagsCount()->orderBy('id')->pluck('tags_count')->map(function ($count): int {
        return (int) $count;
    })->all();

    $this->assertSame([1, 2, 2, 0], $counts);
    $this->assertSame([0, 0, 1, 0], Post::query()->withTagsCount('language')->orderBy('id')->pluck('tags_count')->map(function ($count): int {
        return (int) $count;
    })->all());
});

test('scopes compose with tag models and keys', function () {
    $php = Tag::findByName('php');
    $this->assertNotNull($php);

    $this->assertSame(['php', 'both'], tagTitles(Post::withAnyTags($php)));
    $this->assertSame(['php', 'both'], tagTitles(Post::withAnyTags((int) $php->getKey())));
    $this->assertSame(['both'], tagTitles(Post::withAllTags([$php, 'js'])->where('title', '!=', 'js')));
});

test('eager loading tags', function () {
    $posts = Post::with('tags')->orderBy('id')->get();

    $this->assertSame([['PHP'], ['PHP', 'JS'], ['JS', 'php'], []], $posts->map(function (Post $post): array {
        return $post->tags->pluck('name')->all();
    })->all());
});

test('tags know their models', function () {
    $php = Tag::findByName('php');
    $this->assertNotNull($php);

    $this->assertSame(['php', 'both'], $php->models(Post::class)->orderBy('posts.id')->pluck('title')->all());
    $this->assertCount(1, $php->models(Video::class)->get());
});

test('popular and unused tags', function () {
    Tag::findOrCreate('lonely');

    $this->assertSame(['JS', 'PHP', 'php'], Tag::query()->popular()->limit(3)->pluck('name')->all());
    $this->assertSame(['lonely'], Tag::query()->unused()->pluck('name')->all());
    $this->assertSame(['php'], Tag::query()->ofType('language')->pluck('name')->all());
    $this->assertCount(3, Tag::query()->ofType(null)->get());
});
