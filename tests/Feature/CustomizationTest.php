<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Tests\Concerns\UsesCustomTagSetup;
use Pharaonic\Laravel\Tags\Tests\Fixtures\CustomTag;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Post;

uses(UsesCustomTagSetup::class);

test('the configured tables models and normalizer are used', function () {
    $post = Post::create();

    $tag = $post->attachTag('#Laravel');

    $this->assertInstanceOf(CustomTag::class, $tag);
    $this->assertInstanceOf(CustomTag::class, $post->fresh()->tags[0]);
    $this->assertSame('#Laravel', $tag->label());
    $this->assertTrue(Schema::hasTable('labels'));
    $this->assertFalse(Schema::hasTable('tags'));
    $this->assertSame(1, DB::table('labelables')->count());
    $this->assertTrue($tag->is(Tag::findByName('laravel')));
    $this->assertSame(1, Post::withAnyTags('#LARAVEL')->count());
});

test('morph map aliases are stored', function () {
    Relation::morphMap(['post' => Post::class]);
    $post = Post::create();

    $post->attachTag('a');

    $this->assertSame('post', DB::table('labelables')->value('taggable_type'));
    $this->assertSame(['a'], $post->fresh()->tags->pluck('name')->all());
    $this->assertSame(1, Post::withAnyTags('a')->count());
});
