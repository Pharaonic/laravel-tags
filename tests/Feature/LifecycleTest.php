<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Pharaonic\Laravel\Tags\Exceptions\TagConflictException;
use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Models\Taggable;
use Pharaonic\Laravel\Tags\Models\TagName;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Post;
use Pharaonic\Laravel\Tags\Tests\Fixtures\SoftPost;

test('deleting a model detaches its tags', function () {
    $post = Post::create();
    $post->attachTags(['a', 'b']);

    $post->delete();

    $this->assertSame(0, Taggable::query()->count());
    $this->assertSame(2, Tag::query()->count());
});

test('soft deleting keeps the tags unless configured', function () {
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
});

test('restoring after a soft delete cleanup leaves the tags detached', function () {
    config(['pharaonic.tags.cleanup_on_soft_delete' => true]);
    $post = SoftPost::create();
    $post->attachTags(['a']);

    $post->delete();
    $post->restore();

    $this->assertSame([], $post->fresh()->tags->all());
    $this->assertSame(1, Tag::query()->count());
});

test('force deleting keeps the tags when force delete cleanup is off', function () {
    config(['pharaonic.tags.cleanup_on_force_delete' => false]);
    $post = SoftPost::create();
    $post->attachTags(['a']);

    $post->forceDelete();

    $this->assertSame(1, Taggable::query()->count());
});

test('cleanup on delete can be turned off', function () {
    config(['pharaonic.tags.cleanup_on_force_delete' => false]);
    $post = Post::create();
    $post->attachTags(['a']);

    $post->delete();

    $this->assertSame(1, Taggable::query()->count());
});

test('deleting a tag removes its names and taggings', function () {
    $post = Post::create();
    $tag = $post->attachTag('a');
    $tag->addAlias('alpha');

    $tag->delete();

    $this->assertSame(0, Taggable::query()->count());
    $this->assertSame(0, TagName::query()->count());
    $this->assertCount(0, $post->fresh()->tags);
});

test('delete if unused', function () {
    $used = Post::create()->attachTag('used');
    $unused = Tag::findOrCreate('unused');

    $this->assertFalse($used->deleteIfUnused());
    $this->assertTrue($unused->deleteIfUnused());
    $this->assertFalse($unused->deleteIfUnused());
    $this->assertSame(['used'], Tag::query()->pluck('name')->all());
});

test('a rolled back transaction leaves no tags names or taggings', function () {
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
});

test('a failed write inside the call changes nothing', function () {
    $post = Post::create();
    $post->attachTag('a');

    try {
        $post->syncTags(['b', 'c', 9999]);
    } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $exception) {
        $this->addToAssertionCount(1);
    }

    $this->assertSame(['a'], $post->fresh()->tags->pluck('name')->all());
    $this->assertSame(1, Tag::query()->count());
});

test('a failed rename leaves the tag as it was', function () {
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
});

test('a failed create leaves the tag unsaved', function () {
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
});
