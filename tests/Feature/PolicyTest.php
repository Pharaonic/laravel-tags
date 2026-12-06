<?php

declare(strict_types=1);

use Pharaonic\Laravel\Tags\Exceptions\TagPolicyException;
use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Models\Taggable;
use Pharaonic\Laravel\Tags\Tests\Fixtures\PolicyPost;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Post;

test('without auto create only existing tags are attached', function () {
    config(['pharaonic.tags.policy.auto_create' => false]);
    Tag::query()->create(['name' => 'known']);
    $post = Post::create();

    $post->attachTag('KNOWN');

    $this->assertSame(['known'], $post->tags->pluck('name')->all());
    expect(function () use ($post): void {
        $post->attachTags(['known', 'unknown']);
    })->toThrow(TagPolicyException::class);
    $this->assertSame(1, Tag::query()->count());
    $this->assertSame(1, Taggable::query()->count());
});

test('without auto create find or create only finds', function () {
    config(['pharaonic.tags.policy.auto_create' => false]);

    expect(function (): void {
        Tag::findOrCreate('new');
    })->toThrow(TagPolicyException::class);
    $this->assertSame(0, Tag::query()->count());
});

test('the model policy overrides the configured one', function () {
    Tag::query()->create(['name' => 'known']);
    $post = PolicyPost::create();

    $post->syncTags(['known']);

    expect(function () use ($post): void {
        $post->syncTags(['known', 'unknown']);
    })->toThrow(TagPolicyException::class);
    $this->assertSame(['known'], $post->fresh()->tags->pluck('name')->all());
});

test('a refused name in a bulk call changes nothing in that chunk', function () {
    Tag::query()->create(['name' => 'known']);
    $first = PolicyPost::create();
    $second = PolicyPost::create();

    expect(function () use ($first, $second): void {
        Tag::bulkAttach([$first, $second], ['known', 'new']);
    })->toThrow(TagPolicyException::class);
    $this->assertSame(0, Taggable::query()->count());
    $this->assertNull(Tag::findByName('new'));
});
