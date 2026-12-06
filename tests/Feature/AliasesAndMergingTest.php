<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Tests\Feature;

use Illuminate\Support\Facades\Event;
use InvalidArgumentException;
use Pharaonic\Laravel\Tags\Events\TagAliasAdded;
use Pharaonic\Laravel\Tags\Events\TagDeleted;
use Pharaonic\Laravel\Tags\Events\TagsMerged;
use Pharaonic\Laravel\Tags\Exceptions\TagConflictException;
use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Models\Taggable;
use Pharaonic\Laravel\Tags\Models\TagName;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Post;
use Pharaonic\Laravel\Tags\Tests\TestCase;

class AliasesAndMergingTest extends TestCase
{
    public function test_an_alias_resolves_to_its_tag_everywhere(): void
    {
        $tag = Tag::findOrCreate('JavaScript');
        $tag->addAlias('JS');
        $post = Post::create();

        $attached = $post->attachTag('js');

        $this->assertTrue($attached->is($tag));
        $this->assertTrue($tag->is(Tag::findByName('Js')));
        $this->assertTrue($post->hasTag('JS'));
        $this->assertSame(1, Post::withAnyTags(['js'])->count());
        $this->assertSame(1, Tag::query()->count());
    }

    public function test_adding_an_alias_twice_changes_nothing(): void
    {
        $tag = Tag::findOrCreate('JavaScript');

        $first = $tag->addAlias('JS');
        $second = $tag->addAlias('js');

        $this->assertTrue($first->is($second));
        $this->assertSame(1, $tag->aliases()->count());
    }

    public function test_aliases_are_listed_by_normalized_name(): void
    {
        $tag = Tag::findOrCreate('JavaScript');
        $tag->addAlias('JS');
        $tag->addAlias('ecmascript');
        $tag->addAlias('Ecma');

        $this->assertSame(['Ecma', 'ecmascript', 'JS'], $tag->aliases->pluck('name')->all());
    }

    public function test_an_alias_cannot_be_another_tags_name_or_alias(): void
    {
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
    }

    public function test_a_new_tag_cannot_take_an_alias(): void
    {
        $js = Tag::findOrCreate('JavaScript');
        $js->addAlias('JS');

        $this->assertTrue($js->is(Tag::findOrCreate('js')));
        $this->assertSame(1, Tag::query()->count());
        $this->expectException(TagConflictException::class);

        Tag::query()->create(['name' => 'JS']);
    }

    public function test_aliases_are_scoped_to_the_type(): void
    {
        $language = Tag::findOrCreate('Go', 'language');
        $language->addAlias('golang');
        $game = Tag::findOrCreate('Golang', 'game');

        $this->assertFalse($game->is($language));
        $this->assertNull(Tag::findByName('golang'));
    }

    public function test_remove_alias(): void
    {
        $tag = Tag::findOrCreate('JavaScript');
        $tag->addAlias('JS');

        $this->assertTrue($tag->removeAlias('js'));
        $this->assertFalse($tag->removeAlias('js'));
        $this->assertFalse($tag->removeAlias('JavaScript'));
        $this->assertNull(Tag::findByName('js'));
        $this->assertTrue($tag->is(Tag::findByName('javascript')));
    }

    public function test_alias_events_are_dispatched(): void
    {
        Event::fake([TagAliasAdded::class]);
        $tag = Tag::findOrCreate('JavaScript');

        $tag->addAlias('JS');
        $tag->addAlias('JS');

        Event::assertDispatchedTimes(TagAliasAdded::class, 1);
    }

    public function test_merge_moves_taggings_keeps_the_targets_and_removes_the_source(): void
    {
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
    }

    public function test_merge_without_keeping_the_name_forgets_it(): void
    {
        $source = Tag::findOrCreate('js');
        $target = Tag::findOrCreate('JavaScript');

        $source->mergeInto($target);

        $this->assertNull(Tag::findByName('js'));
        $this->assertSame(1, TagName::query()->count());
    }

    public function test_merge_dispatches_only_tags_merged(): void
    {
        Event::fake([TagsMerged::class, TagDeleted::class]);
        $source = Tag::findOrCreate('js');
        $target = Tag::findOrCreate('JavaScript');
        Post::create()->attachTag($source);

        $source->mergeInto($target);

        Event::assertDispatched(TagsMerged::class, function (TagsMerged $event) use ($source, $target): bool {
            return $event->source->is($source) && $event->target->is($target) && $event->movedTaggings === 1;
        });
        Event::assertNotDispatched(TagDeleted::class);
    }

    public function test_merge_refuses_itself_and_other_types(): void
    {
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
    }
}
