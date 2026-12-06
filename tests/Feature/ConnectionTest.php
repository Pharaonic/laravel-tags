<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Tests\Concerns\UsesOtherConnection;
use Pharaonic\Laravel\Tags\Tests\Fixtures\OtherConnectionPost;

uses(UsesOtherConnection::class);

test('the migrations create the tables on the configured connection', function () {
    $this->assertTrue(DB::connection('other')->getSchemaBuilder()->hasTable('tags'));
    $this->assertTrue(DB::connection('other')->getSchemaBuilder()->hasTable('tag_names'));
    $this->assertTrue(DB::connection('other')->getSchemaBuilder()->hasTable('taggables'));

    if (DB::connection()->getDriverName() === 'sqlite') {
        // Two in-memory SQLite connections are two databases.
        $this->assertFalse(DB::connection()->getSchemaBuilder()->hasTable('tags'));
    }
});

test('writes relations scopes and cleanup use the configured connection', function () {
    $post = OtherConnectionPost::create();

    $post->attachTags(['a', 'b']);
    $post->syncTags(['b', 'c']);

    $this->assertSame('other', Tag::query()->getConnection()->getName());
    $this->assertSame(['b', 'c'], OtherConnectionPost::with('tags')->findOrFail($post->getKey())->tags->pluck('name')->all());
    $this->assertSame(1, OtherConnectionPost::withAnyTags(['c'])->count());

    $post->delete();

    $this->assertSame(0, DB::connection('other')->table('taggables')->count());
    $this->assertSame(3, Tag::query()->count());
});

test('a rollback on the configured connection undoes the tagging', function () {
    $post = OtherConnectionPost::create();

    try {
        DB::connection('other')->transaction(function () use ($post): void {
            $post->attachTag('lost');

            throw new RuntimeException('rollback');
        });
    } catch (RuntimeException $exception) {
        $this->assertSame('rollback', $exception->getMessage());
    }

    $this->assertNull(Tag::findByName('lost'));
    $this->assertSame(0, DB::connection('other')->table('taggables')->count());
});
