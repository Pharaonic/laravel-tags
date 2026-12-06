<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Models\Taggable;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Post;

test('attach creates missing tags and reuses existing ones', function () {
    $post = Post::create();
    $existing = Tag::findOrCreate('Laravel');

    $tags = $post->attachTags(['laravel', 'PHP']);

    $this->assertSame(2, Tag::query()->count());
    $this->assertTrue($tags[0]->is($existing));
    $this->assertSame('PHP', $tags[1]->name);
    $this->assertSame(['Laravel', 'PHP'], $post->tags->pluck('name')->all());
});

test('attach tag returns the tag and keeps an attached tag in place', function () {
    $post = Post::create();
    $post->attachTags(['one', 'two']);

    $tag = $post->attachTag('one');

    $this->assertSame('one', $tag->name);
    $this->assertSame(['one', 'two'], $post->fresh()->tags->pluck('name')->all());
    $this->assertSame(2, Taggable::query()->count());
});

test('attach accepts models and integer keys', function () {
    $post = Post::create();
    $php = Tag::findOrCreate('php');
    $js = Tag::findOrCreate('js');

    $post->attachTags([$php, (int) $js->getKey()]);

    $this->assertSame(['php', 'js'], $post->tags->pluck('name')->all());
});

test('numeric strings are names not keys', function () {
    $post = Post::create();
    $first = Tag::findOrCreate('first');

    $post->attachTag((string) $first->getKey());

    $this->assertSame([(string) $first->getKey()], $post->tags->pluck('name')->all());
    $this->assertSame(2, Tag::query()->count());
});

test('unknown keys fail without attaching anything', function () {
    $post = Post::create();

    try {
        $post->attachTags(['valid', 999999]);
        $this->fail('An unknown key was accepted.');
    } catch (ModelNotFoundException $exception) {
        $this->assertSame(0, Taggable::query()->count());
    }

    $this->assertSame(0, Tag::query()->count());
});

test('detach returns whether the model had the tag', function () {
    $post = Post::create();
    $post->attachTags(['a', 'b']);

    $this->assertTrue($post->detachTag('A'));
    $this->assertFalse($post->detachTag('a'));
    $this->assertFalse($post->detachTag('missing'));
    $this->assertSame(['b'], $post->fresh()->tags->pluck('name')->all());
    $this->assertSame(2, Tag::query()->count());
});

test('sync attaches the missing tags and detaches the others', function () {
    $post = Post::create();
    $post->attachTags(['a', 'b', 'c']);

    $result = $post->syncTags(['c', 'd', 'a']);

    $this->assertSame(['d'], $result['attached']->pluck('name')->all());
    $this->assertSame(['b'], $result['detached']->pluck('name')->all());
    $this->assertSame([], $result['updated']->all());
    $this->assertSame(['a', 'c', 'd'], $post->fresh()->tags->pluck('name')->all());
});

test('sync with nothing detaches everything', function () {
    $post = Post::create();
    $post->attachTags(['a', 'b']);

    $result = $post->syncTags([]);

    $this->assertCount(2, $result['detached']);
    $this->assertCount(0, $post->fresh()->tags);
});

test('clear detaches every tag', function () {
    $post = Post::create();
    $post->attachTags(['a', 'b']);

    $this->assertSame(2, $post->clearTags());
    $this->assertSame(0, $post->clearTags());
    $this->assertSame(2, Tag::query()->count());
});

test('has tag reads the loaded relation and the database alike', function () {
    $post = Post::create();
    $post->attachTags(['a', 'b']);
    $fresh = Post::query()->findOrFail($post->getKey());

    $this->assertTrue($fresh->hasTag('A'));
    $this->assertTrue($fresh->hasAnyTags(['x', 'b']));
    $this->assertTrue($fresh->hasAllTags(['a', 'b']));
    $this->assertFalse($fresh->hasAllTags(['a', 'x']));
    $this->assertTrue($fresh->hasAllTags([]));
    $this->assertFalse($fresh->hasAnyTags([]));

    $fresh->load('tags');

    $this->assertTrue($fresh->hasTag('a'));
    $this->assertFalse($fresh->hasTag('x'));
});

test('a string list is accepted as a comma free list of names', function () {
    $post = Post::create();

    $post->attachTags('one tag, with a comma');

    $this->assertSame(['one tag, with a comma'], $post->tags->pluck('name')->all());
});

test('invalid input is refused', function () {
    $post = Post::create();

    foreach ([[1.5], [null], [['nested']], ['   '], [new \stdClass]] as $input) {
        try {
            $post->attachTags($input);
            $this->fail('Invalid input was accepted: '.json_encode($input));
        } catch (InvalidArgumentException $exception) {
            $this->addToAssertionCount(1);
        }
    }

    $this->assertSame(0, Tag::query()->count());
});

test('an unsaved model cannot be tagged', function () {
    $this->expectException(InvalidArgumentException::class);

    (new Post)->attachTag('a');
});

test('the same name twice in one call is one tag', function () {
    $post = Post::create();

    $tags = $post->attachTags(['Tag', 'tag', ' TAG ']);

    $this->assertCount(1, $tags);
    $this->assertSame(1, Taggable::query()->count());
});
