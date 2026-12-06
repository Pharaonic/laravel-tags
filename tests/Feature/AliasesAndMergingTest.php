<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Pharaonic\Laravel\Tags\Events\TagAliasAdded;
use Pharaonic\Laravel\Tags\Events\TagDeleted;
use Pharaonic\Laravel\Tags\Events\TagsMerged;
use Pharaonic\Laravel\Tags\Exceptions\TagConflictException;
use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Models\Taggable;
use Pharaonic\Laravel\Tags\Models\TagName;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Post;

test('an alias resolves to its tag everywhere', function () {
    $tag = Tag::findOrCreate('JavaScript');
    $tag->addAlias('JS');
    $post = Post::create();

    $attached = $post->attachTag('js');

    $this->assertTrue($attached->is($tag));
    $this->assertTrue($tag->is(Tag::findByName('Js')));
    $this->assertTrue($post->hasTag('JS'));
    $this->assertSame(1, Post::withAnyTags(['js'])->count());
    $this->assertSame(1, Tag::query()->count());
});

test('adding an alias twice changes nothing', function () {
    $tag = Tag::findOrCreate('JavaScript');

    $first = $tag->addAlias('JS');
    $second = $tag->addAlias('js');

    $this->assertTrue($first->is($second));
    $this->assertSame(1, $tag->aliases()->count());
});

test('aliases are listed by normalized name', function () {
    $tag = Tag::findOrCreate('JavaScript');
    $tag->addAlias('JS');
    $tag->addAlias('ecmascript');
    $tag->addAlias('Ecma');

    $this->assertSame(['Ecma', 'ecmascript', 'JS'], $tag->aliases->pluck('name')->all());
});

test('an alias cannot be another tags name or alias', function () {
    $php = Tag::findOrCreate('PHP');
    $js = Tag::findOrCreate('JavaScript');
    $js->addAlias('ecmascript');

    foreach (['javascript', 'ECMAScript'] as $alias) {
        try {
            $php->addAlias($alias);
            $this->fail('Took the name '.$alias);
        } catch (TagConflictException $exception) {
            $this->addToAssertionCount(1);
        }
    }

    $this->assertSame(0, $php->aliases()->count());
});

test('a new tag cannot take an alias', function () {
    $js = Tag::findOrCreate('JavaScript');
    $js->addAlias('JS');

    $this->assertTrue($js->is(Tag::findOrCreate('js')));
    $this->assertSame(1, Tag::query()->count());
    $this->expectException(TagConflictException::class);

    Tag::query()->create(['name' => 'JS']);
});

test('aliases are scoped to the type', function () {
    $language = Tag::findOrCreate('Go', 'language');
    $language->addAlias('golang');
    $game = Tag::findOrCreate('Golang', 'game');

    $this->assertFalse($game->is($language));
    $this->assertNull(Tag::findByName('golang'));
});

test('remove alias', function () {
    $tag = Tag::findOrCreate('JavaScript');
    $tag->addAlias('JS');

    $this->assertTrue($tag->removeAlias('js'));
    $this->assertFalse($tag->removeAlias('js'));
    $this->assertFalse($tag->removeAlias('JavaScript'));
    $this->assertNull(Tag::findByName('js'));
    $this->assertTrue($tag->is(Tag::findByName('javascript')));
});

test('alias events are dispatched', function () {
    Event::fake([TagAliasAdded::class]);
    $tag = Tag::findOrCreate('JavaScript');

    $tag->addAlias('JS');
    $tag->addAlias('JS');

    Event::assertDispatchedTimes(TagAliasAdded::class, 1);
});

test('merge moves taggings keeps the targets and removes the source', function () {
    $source = Tag::findOrCreate('js');
    $source->addAlias('ecmascript');
    $target = Tag::findOrCreate('JavaScript');
    $one = Post::create();
    $two = Post::create();
    $one->attachTag($source, null, ['from' => 'source']);
    $two->attachTag($source);
    $two->attachTag($target, null, ['from' => 'target']);

    $merged = $source->mergeInto($target, true);

    $this->assertTrue($merged->is($target));
    $this->assertFalse(Tag::query()->whereKey($source->getKey())->exists());
    $this->assertSame(2, Taggable::query()->count());
    $this->assertSame(['JavaScript'], $one->fresh()->tags->pluck('name')->all());
    $this->assertSame(['from' => 'source'], $one->fresh()->tags[0]->pivot->metadata);
    $this->assertSame(['from' => 'target'], $two->fresh()->tags[0]->pivot->metadata);
    $this->assertTrue($target->is(Tag::findByName('js')));
    $this->assertTrue($target->is(Tag::findByName('ecmascript')));
});

test('merge without keeping the name forgets it', function () {
    $source = Tag::findOrCreate('js');
    $target = Tag::findOrCreate('JavaScript');

    $source->mergeInto($target);

    $this->assertNull(Tag::findByName('js'));
    $this->assertSame(1, TagName::query()->count());
});

test('merge dispatches only tags merged', function () {
    Event::fake([TagsMerged::class, TagDeleted::class]);
    $source = Tag::findOrCreate('js');
    $target = Tag::findOrCreate('JavaScript');
    Post::create()->attachTag($source);

    $source->mergeInto($target);

    Event::assertDispatched(TagsMerged::class, function (TagsMerged $event) use ($source, $target): bool {
        return $event->source->is($source) && $event->target->is($target) && $event->movedTaggings === 1;
    });
    Event::assertNotDispatched(TagDeleted::class);
});

test('merge refuses itself and other types', function () {
    $tag = Tag::findOrCreate('php');
    $typed = Tag::findOrCreate('php', 'language');

    foreach ([[$tag, $tag], [$tag, $typed]] as [$source, $target]) {
        try {
            $source->mergeInto($target);
            $this->fail('Merged an invalid pair.');
        } catch (InvalidArgumentException $exception) {
            $this->addToAssertionCount(1);
        }
    }

    $this->assertSame(2, Tag::query()->count());
});
