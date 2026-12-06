<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Tests\Feature;

use Pharaonic\Laravel\Tags\Exceptions\TagPolicyException;
use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Models\Taggable;
use Pharaonic\Laravel\Tags\Tests\Fixtures\PolicyPost;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Post;
use Pharaonic\Laravel\Tags\Tests\TestCase;

class PolicyTest extends TestCase
{
    public function test_without_auto_create_only_existing_tags_are_attached(): void
    {
        config(['pharaonic.tags.policy.auto_create' => false]);
        Tag::query()->create(['name' => 'known']);
        $post = Post::create();

        $post->attachTag('KNOWN');

        $this->assertSame(['known'], $post->tags->pluck('name')->all());
        $this->assertRefused(function () use ($post): void {
            $post->attachTags(['known', 'unknown']);
        });
        $this->assertSame(1, Tag::query()->count());
        $this->assertSame(1, Taggable::query()->count());
    }

    public function test_without_auto_create_find_or_create_only_finds(): void
    {
        config(['pharaonic.tags.policy.auto_create' => false]);

        $this->assertRefused(function (): void {
            Tag::findOrCreate('new');
        });
        $this->assertSame(0, Tag::query()->count());
    }

    public function test_the_model_policy_overrides_the_configured_one(): void
    {
        Tag::query()->create(['name' => 'known']);
        $post = PolicyPost::create();

        $post->syncTags(['known']);

        $this->assertRefused(function () use ($post): void {
            $post->syncTags(['known', 'unknown']);
        });
        $this->assertSame(['known'], $post->fresh()->tags->pluck('name')->all());
    }

    public function test_a_refused_name_in_a_bulk_call_changes_nothing_in_that_chunk(): void
    {
        Tag::query()->create(['name' => 'known']);
        $first = PolicyPost::create();
        $second = PolicyPost::create();

        $this->assertRefused(function () use ($first, $second): void {
            Tag::bulkAttach([$first, $second], ['known', 'new']);
        });
        $this->assertSame(0, Taggable::query()->count());
        $this->assertNull(Tag::findByName('new'));
    }

    private function assertRefused(callable $callback): void
    {
        try {
            $callback();
        } catch (TagPolicyException $exception) {
            return;
        }

        $this->fail('The auto_create policy did not refuse the change.');
    }
}
