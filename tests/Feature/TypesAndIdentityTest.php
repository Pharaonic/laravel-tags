<?php

declare(strict_types=1);

use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Models\TagName;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Post;

test('names are compared case insensitively and unicode normalized', function () {
    $tag = Tag::findOrCreate("  Cafe\u{0301}   Society ");

    $this->assertSame("Caf\u{00e9} Society", $tag->name);
    $this->assertTrue($tag->is(Tag::findByName('CAFÉ SOCIETY')));
    $this->assertTrue($tag->is(Tag::findByName("caf\u{00e9}\u{00a0}society")));
    $this->assertTrue($tag->is(Tag::findByName('ＣＡＦＥ́ society')));
});

test('case folding matches full unicode folds', function () {
    $tag = Tag::findOrCreate('Straße');

    $this->assertTrue($tag->is(Tag::findByName('STRASSE')));
    $this->assertTrue(Tag::findOrCreate('ΣΊΣΥΦΟΣ')->is(Tag::findByName('σίσυφος')));
});

test('invisible characters do not make a new name', function () {
    $tag = Tag::findOrCreate('data science');

    $this->assertTrue($tag->is(Tag::findByName("data\u{200b} science")));
    $this->assertTrue($tag->is(Tag::findByName("data\tscience")));
});

test('empty and too long names are refused', function () {
    foreach (['', '   ', "\u{200b}", str_repeat('a', 256)] as $name) {
        try {
            Tag::findOrCreate($name);
            $this->fail('Accepted the name '.json_encode($name));
        } catch (InvalidArgumentException $exception) {
            $this->addToAssertionCount(1);
        }
    }

    $this->assertSame(255, mb_strlen(Tag::findOrCreate(str_repeat('ä', 255))->name));
});

test('the same name in two types is two tags', function () {
    $untyped = Tag::findOrCreate('Laravel');
    $framework = Tag::findOrCreate('Laravel', 'framework');

    $this->assertFalse($untyped->is($framework));
    $this->assertNull($untyped->type);
    $this->assertSame('framework', $framework->type);
    $this->assertTrue($framework->is(Tag::findByName('laravel', 'framework')));
    $this->assertTrue($untyped->is(Tag::findByName('laravel')));
});

test('attach resolves names in the given type', function () {
    $post = Post::create();

    $post->attachTags(['php'], 'language');
    $post->attachTags(['php']);

    $this->assertSame(['language', null], $post->tags->pluck('type')->all());
    $this->assertSame(['php'], $post->tagsOfType('language')->pluck('name')->all());
    $this->assertCount(1, $post->tagsOfType(null));
});

test('detach and sync default to every type and null means untyped', function () {
    $post = Post::create();
    $post->attachTags(['php'], 'language');
    $post->attachTags(['php', 'web']);

    $this->assertSame(1, $post->detachTags(['php'], null));
    $this->assertSame(['php', 'web'], $post->fresh()->tags->pluck('name')->all());
    $this->assertSame(1, $post->detachTags(['php']));

    $post->attachTags(['go'], 'language');
    $result = $post->syncTags(['rust'], 'language');

    $this->assertSame(['rust'], $result['attached']->pluck('name')->all());
    $this->assertSame(['go'], $result['detached']->pluck('name')->all());
    $this->assertSame(['web', 'rust'], $post->fresh()->tags->pluck('name')->all());
});

test('a tag of another type given as a model is refused for that type', function () {
    $post = Post::create();
    $tag = Tag::findOrCreate('php', 'language');

    $this->expectException(InvalidArgumentException::class);

    $post->attachTag($tag, 'topic');
});

test('invalid types are refused', function () {
    foreach (['', '*', ' padded', str_repeat('t', 65)] as $type) {
        try {
            Tag::findOrCreate('name', $type);
            $this->fail('Accepted the type '.json_encode($type));
        } catch (InvalidArgumentException $exception) {
            $this->addToAssertionCount(1);
        }
    }

    $this->assertSame(0, Tag::query()->count());
});

test('the type of a saved tag cannot change', function () {
    $tag = Tag::findOrCreate('php', 'language');
    $tag->type = 'topic';

    $this->expectException(LogicException::class);

    $tag->save();
});

test('rename keeps the identity in step', function () {
    $tag = Tag::findOrCreate('Larvel');

    $tag->rename('Laravel', true);

    $this->assertSame('Laravel', $tag->fresh()->name);
    $this->assertTrue($tag->is(Tag::findByName('larvel')));
    $this->assertTrue($tag->is(Tag::findByName('LARAVEL')));
    $this->assertSame(['larvel'], $tag->aliases()->pluck('normalized')->all());

    $tag->rename('Laravel Framework');

    $this->assertNull(Tag::findByName('laravel'));
    $this->assertSame(2, TagName::query()->where('tag_id', $tag->getKey())->count());
});

test('rename to a name of another tag is a conflict', function () {
    Tag::findOrCreate('php');
    $other = Tag::findOrCreate('js');

    try {
        $other->rename('PHP');
        $this->fail('Renamed onto another tag.');
    } catch (\Pharaonic\Laravel\Tags\Exceptions\TagConflictException $exception) {
        $this->assertSame('js', $other->fresh()->name);
    }
});

test('slugs are made from the name and unique', function () {
    $one = Tag::findOrCreate('Hello World');
    $two = Tag::findOrCreate('Hello World', 'other');

    $this->assertSame('hello-world', $one->slug);
    $this->assertNotSame($one->slug, $two->slug);
    $this->assertStringStartsWith('hello-world', (string) $two->slug);
});

test('slugs do not change on rename by default', function () {
    $tag = Tag::findOrCreate('First');

    $tag->rename('Second');

    $this->assertSame('first', $tag->fresh()->slug);
});

test('slugs follow the name when configured', function () {
    config(['pharaonic.tags.slug.on_update' => true]);
    $tag = Tag::findOrCreate('First');

    $tag->rename('Second');

    $this->assertSame('second', $tag->fresh()->slug);
});

test('names that differ by accents or diacritics are different tags', function () {
    $plain = Tag::findOrCreate('cafe');
    $accented = Tag::findOrCreate('café');
    $arabic = Tag::findOrCreate('علم');
    $voweled = Tag::findOrCreate('عِلْم');

    $this->assertFalse($plain->is($accented));
    $this->assertFalse($arabic->is($voweled));
    $this->assertTrue($accented->is(Tag::findByName('CAFÉ')));
    $this->assertSame(4, Tag::query()->count());

    $post = Post::create();
    $post->attachTags(['cafe', 'café']);
    $this->assertSame(['cafe', 'café'], $post->tags->pluck('name')->all());
});
