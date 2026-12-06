<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Pharaonic\Laravel\Tags\Exceptions\TagConflictException;
use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Models\Taggable;
use Pharaonic\Laravel\Tags\Models\TagName;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Post;
use Pharaonic\Laravel\Tags\Tests\Fixtures\SoftPost;
use Pharaonic\Laravel\Tags\Tests\TestCase;
use RuntimeException;

class LifecycleTest extends TestCase
{
    public function test_deleting_a_model_detaches_its_tags(): void
    {
        $post = Post::create();
        $post->attachTags(['a', 'b']);

        $post->delete();

        $this->assertSame(0, Taggable::query()->count());
        $this->assertSame(2, Tag::query()->count());
    }

    public function test_soft_deleting_keeps_the_tags_unless_configured(): void
    {
        $post = SoftPost::create();
        $post->attachTags(['a']);

        $post->delete();
        $this->assertSame(1, Taggable::query()->count());

        $post->restore();
        $this->assertSame(['a'], $post->fresh()->tags->pluck('name')->all());

        $post->forceDelete();
        $this->assertSame(0, Taggable::query()->count());

        config(['pharaonic.tags.cleanup_on_soft_delete' => true]);
        $other = SoftPost::create();
        $other->attachTags(['a']);
        $other->delete();
        $this->assertSame(0, Taggable::query()->count());
    }

    public function test_restoring_after_a_soft_delete_cleanup_leaves_the_tags_detached(): void
    {
        config(['pharaonic.tags.cleanup_on_soft_delete' => true]);
        $post = SoftPost::create();
        $post->attachTags(['a']);

        $post->delete();
        $post->restore();

        $this->assertSame([], $post->fresh()->tags->all());
        $this->assertSame(1, Tag::query()->count());
    }

    public function test_force_deleting_keeps_the_tags_when_force_delete_cleanup_is_off(): void
    {
        config(['pharaonic.tags.cleanup_on_force_delete' => false]);
        $post = SoftPost::create();
        $post->attachTags(['a']);

        $post->forceDelete();

        $this->assertSame(1, Taggable::query()->count());
    }

    public function test_cleanup_on_delete_can_be_turned_off(): void
    {
        config(['pharaonic.tags.cleanup_on_force_delete' => false]);
        $post = Post::create();
        $post->attachTags(['a']);

        $post->delete();

        $this->assertSame(1, Taggable::query()->count());
    }

    public function test_deleting_a_tag_removes_its_names_and_taggings(): void
    {
        $post = Post::create();
        $tag = $post->attachTag('a');
        $tag->addAlias('alpha');

        $tag->delete();

        $this->assertSame(0, Taggable::query()->count());
        $this->assertSame(0, TagName::query()->count());
        $this->assertCount(0, $post->fresh()->tags);
    }

    public function test_delete_if_unused(): void
    {
        $used = Post::create()->attachTag('used');
        $unused = Tag::findOrCreate('unused');

        $this->assertFalse($used->deleteIfUnused());
        $this->assertTrue($unused->deleteIfUnused());
        $this->assertFalse($unused->deleteIfUnused());
        $this->assertSame(['used'], Tag::query()->pluck('name')->all());
    }

    public function test_a_rolled_back_transaction_leaves_no_tags_names_or_taggings(): void
    {
        $post = Post::create();

        try {
            DB::transaction(function () use ($post): void {
                $post->attachTags(['a', 'b']);
                Tag::findOrCreate('c')->addAlias('see');

                throw new RuntimeException('rollback');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('rollback', $exception->getMessage());
        }

        $this->assertSame(0, Tag::query()->count());
        $this->assertSame(0, TagName::query()->count());
        $this->assertSame(0, Taggable::query()->count());
    }

    public function test_a_failed_write_inside_the_call_changes_nothing(): void
    {
        $post = Post::create();
        $post->attachTag('a');

        try {
            $post->syncTags(['b', 'c', 9999]);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $exception) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame(['a'], $post->fresh()->tags->pluck('name')->all());
        $this->assertSame(1, Tag::query()->count());
    }

    public function test_a_failed_rename_leaves_the_tag_as_it_was(): void
    {
        $php = Tag::findOrCreate('php');
        $laravel = Tag::findOrCreate('laravel');

        try {
            $laravel->rename('PHP');
            $this->fail('A rename to a taken name was accepted.');
        } catch (TagConflictException $exception) {
            $this->assertSame('laravel', $laravel->name);
            $this->assertSame([], $laravel->getDirty());
        }

        // A later save must not write the refused name.
        $php->rename('python');
        $laravel->position = 5;
        $laravel->save();

        $this->assertTrue($laravel->is(Tag::findByName('laravel')));
        $this->assertNull(Tag::findByName('php'));
        $this->assertSame('laravel', $laravel->fresh()->name);
    }

    public function test_a_failed_create_leaves_the_tag_unsaved(): void
    {
        Tag::findOrCreate('taken');
        $tag = new Tag(['name' => 'TAKEN']);

        try {
            $tag->save();
            $this->fail('A second tag with a taken name was saved.');
        } catch (TagConflictException $exception) {
            $this->assertFalse($tag->exists);
            $this->assertNull($tag->getKey());
        }

        $this->assertSame(1, Tag::query()->count());
    }
}
