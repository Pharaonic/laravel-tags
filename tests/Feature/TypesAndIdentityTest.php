<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Tests\Feature;

use InvalidArgumentException;
use LogicException;
use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Models\TagName;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Post;
use Pharaonic\Laravel\Tags\Tests\TestCase;

class TypesAndIdentityTest extends TestCase
{
    public function test_names_are_compared_case_insensitively_and_unicode_normalized(): void
    {
        $tag = Tag::findOrCreate("  Cafe\u{0301}   Society ");

        $this->assertSame("Caf\u{00e9} Society", $tag->name);
        $this->assertTrue($tag->is(Tag::findByName('CAFÉ SOCIETY')));
        $this->assertTrue($tag->is(Tag::findByName("caf\u{00e9}\u{00a0}society")));
        $this->assertTrue($tag->is(Tag::findByName('ＣＡＦＥ́ society')));
    }

    public function test_case_folding_matches_full_unicode_folds(): void
    {
        $tag = Tag::findOrCreate('Straße');

        $this->assertTrue($tag->is(Tag::findByName('STRASSE')));
        $this->assertTrue(Tag::findOrCreate('ΣΊΣΥΦΟΣ')->is(Tag::findByName('σίσυφος')));
    }

    public function test_invisible_characters_do_not_make_a_new_name(): void
    {
        $tag = Tag::findOrCreate('data science');

        $this->assertTrue($tag->is(Tag::findByName("data\u{200b} science")));
        $this->assertTrue($tag->is(Tag::findByName("data\tscience")));
    }

    public function test_empty_and_too_long_names_are_refused(): void
    {
        foreach (['', '   ', "\u{200b}", str_repeat('a', 256)] as $name) {
            try {
                Tag::findOrCreate($name);
                $this->fail('Accepted the name '.json_encode($name));
            } catch (InvalidArgumentException $exception) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(255, mb_strlen(Tag::findOrCreate(str_repeat('ä', 255))->name));
    }

    public function test_the_same_name_in_two_types_is_two_tags(): void
    {
        $untyped = Tag::findOrCreate('Laravel');
        $framework = Tag::findOrCreate('Laravel', 'framework');

        $this->assertFalse($untyped->is($framework));
        $this->assertNull($untyped->type);
        $this->assertSame('framework', $framework->type);
        $this->assertTrue($framework->is(Tag::findByName('laravel', 'framework')));
        $this->assertTrue($untyped->is(Tag::findByName('laravel')));
    }

    public function test_attach_resolves_names_in_the_given_type(): void
    {
        $post = Post::create();

        $post->attachTags(['php'], 'language');
        $post->attachTags(['php']);

        $this->assertSame(['language', null], $post->tags->pluck('type')->all());
        $this->assertSame(['php'], $post->tagsOfType('language')->pluck('name')->all());
        $this->assertCount(1, $post->tagsOfType(null));
    }

    public function test_detach_and_sync_default_to_every_type_and_null_means_untyped(): void
    {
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
    }

    public function test_a_tag_of_another_type_given_as_a_model_is_refused_for_that_type(): void
    {
        $post = Post::create();
        $tag = Tag::findOrCreate('php', 'language');

        $this->expectException(InvalidArgumentException::class);

        $post->attachTag($tag, 'topic');
    }

    public function test_invalid_types_are_refused(): void
    {
        foreach (['', '*', ' padded', str_repeat('t', 65)] as $type) {
            try {
                Tag::findOrCreate('name', $type);
                $this->fail('Accepted the type '.json_encode($type));
            } catch (InvalidArgumentException $exception) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(0, Tag::query()->count());
    }

    public function test_the_type_of_a_saved_tag_cannot_change(): void
    {
        $tag = Tag::findOrCreate('php', 'language');
        $tag->type = 'topic';

        $this->expectException(LogicException::class);

        $tag->save();
    }

    public function test_rename_keeps_the_identity_in_step(): void
    {
        $tag = Tag::findOrCreate('Larvel');

        $tag->rename('Laravel', true);

        $this->assertSame('Laravel', $tag->fresh()->name);
        $this->assertTrue($tag->is(Tag::findByName('larvel')));
        $this->assertTrue($tag->is(Tag::findByName('LARAVEL')));
        $this->assertSame(['larvel'], $tag->aliases()->pluck('normalized')->all());

        $tag->rename('Laravel Framework');

        $this->assertNull(Tag::findByName('laravel'));
        $this->assertSame(2, TagName::query()->where('tag_id', $tag->getKey())->count());
    }

    public function test_rename_to_a_name_of_another_tag_is_a_conflict(): void
    {
        Tag::findOrCreate('php');
        $other = Tag::findOrCreate('js');

        try {
            $other->rename('PHP');
            $this->fail('Renamed onto another tag.');
        } catch (\Pharaonic\Laravel\Tags\Exceptions\TagConflictException $exception) {
            $this->assertSame('js', $other->fresh()->name);
        }
    }

    public function test_slugs_are_made_from_the_name_and_unique(): void
    {
        $one = Tag::findOrCreate('Hello World');
        $two = Tag::findOrCreate('Hello World', 'other');

        $this->assertSame('hello-world', $one->slug);
        $this->assertNotSame($one->slug, $two->slug);
        $this->assertStringStartsWith('hello-world', (string) $two->slug);
    }

    public function test_slugs_do_not_change_on_rename_by_default(): void
    {
        $tag = Tag::findOrCreate('First');

        $tag->rename('Second');

        $this->assertSame('first', $tag->fresh()->slug);
    }

    public function test_slugs_follow_the_name_when_configured(): void
    {
        config(['pharaonic.tags.slug.on_update' => true]);
        $tag = Tag::findOrCreate('First');

        $tag->rename('Second');

        $this->assertSame('second', $tag->fresh()->slug);
    }

    public function test_names_that_differ_by_accents_or_diacritics_are_different_tags(): void
    {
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
    }
}
