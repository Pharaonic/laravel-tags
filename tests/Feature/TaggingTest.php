<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Tests\Feature;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use InvalidArgumentException;
use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Models\Taggable;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Post;
use Pharaonic\Laravel\Tags\Tests\TestCase;

class TaggingTest extends TestCase
{
    public function test_attach_creates_missing_tags_and_reuses_existing_ones(): void
    {
        $post = Post::create();
        $existing = Tag::findOrCreate('Laravel');

        $tags = $post->attachTags(['laravel', 'PHP']);

        $this->assertSame(2, Tag::query()->count());
        $this->assertTrue($tags[0]->is($existing));
        $this->assertSame('PHP', $tags[1]->name);
        $this->assertSame(['Laravel', 'PHP'], $post->tags->pluck('name')->all());
    }

    public function test_attach_tag_returns_the_tag_and_keeps_an_attached_tag_in_place(): void
    {
        $post = Post::create();
        $post->attachTags(['one', 'two']);

        $tag = $post->attachTag('one');

        $this->assertSame('one', $tag->name);
        $this->assertSame(['one', 'two'], $post->fresh()->tags->pluck('name')->all());
        $this->assertSame(2, Taggable::query()->count());
    }

    public function test_attach_accepts_models_and_integer_keys(): void
    {
        $post = Post::create();
        $php = Tag::findOrCreate('php');
        $js = Tag::findOrCreate('js');

        $post->attachTags([$php, (int) $js->getKey()]);

        $this->assertSame(['php', 'js'], $post->tags->pluck('name')->all());
    }

    public function test_numeric_strings_are_names_not_keys(): void
    {
        $post = Post::create();
        $first = Tag::findOrCreate('first');

        $post->attachTag((string) $first->getKey());

        $this->assertSame([(string) $first->getKey()], $post->tags->pluck('name')->all());
        $this->assertSame(2, Tag::query()->count());
    }

    public function test_unknown_keys_fail_without_attaching_anything(): void
    {
        $post = Post::create();

        try {
            $post->attachTags(['valid', 999999]);
            $this->fail('An unknown key was accepted.');
        } catch (ModelNotFoundException $exception) {
            $this->assertSame(0, Taggable::query()->count());
        }

        $this->assertSame(0, Tag::query()->count());
    }

    public function test_detach_returns_whether_the_model_had_the_tag(): void
    {
        $post = Post::create();
        $post->attachTags(['a', 'b']);

        $this->assertTrue($post->detachTag('A'));
        $this->assertFalse($post->detachTag('a'));
        $this->assertFalse($post->detachTag('missing'));
        $this->assertSame(['b'], $post->fresh()->tags->pluck('name')->all());
        $this->assertSame(2, Tag::query()->count());
    }

    public function test_sync_attaches_the_missing_tags_and_detaches_the_others(): void
    {
        $post = Post::create();
        $post->attachTags(['a', 'b', 'c']);

        $result = $post->syncTags(['c', 'd', 'a']);

        $this->assertSame(['d'], $result['attached']->pluck('name')->all());
        $this->assertSame(['b'], $result['detached']->pluck('name')->all());
        $this->assertSame([], $result['updated']->all());
        $this->assertSame(['a', 'c', 'd'], $post->fresh()->tags->pluck('name')->all());
    }

    public function test_sync_with_nothing_detaches_everything(): void
    {
        $post = Post::create();
        $post->attachTags(['a', 'b']);

        $result = $post->syncTags([]);

        $this->assertCount(2, $result['detached']);
        $this->assertCount(0, $post->fresh()->tags);
    }

    public function test_clear_detaches_every_tag(): void
    {
        $post = Post::create();
        $post->attachTags(['a', 'b']);

        $this->assertSame(2, $post->clearTags());
        $this->assertSame(0, $post->clearTags());
        $this->assertSame(2, Tag::query()->count());
    }

    public function test_has_tag_reads_the_loaded_relation_and_the_database_alike(): void
    {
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
    }

    public function test_a_string_list_is_accepted_as_a_comma_free_list_of_names(): void
    {
        $post = Post::create();

        $post->attachTags('one tag, with a comma');

        $this->assertSame(['one tag, with a comma'], $post->tags->pluck('name')->all());
    }

    public function test_invalid_input_is_refused(): void
    {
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
    }

    public function test_an_unsaved_model_cannot_be_tagged(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Post)->attachTag('a');
    }

    public function test_the_same_name_twice_in_one_call_is_one_tag(): void
    {
        $post = Post::create();

        $tags = $post->attachTags(['Tag', 'tag', ' TAG ']);

        $this->assertCount(1, $tags);
        $this->assertSame(1, Taggable::query()->count());
    }
}
