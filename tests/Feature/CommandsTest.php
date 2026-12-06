<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Models\Taggable;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Post;

test('prune reports then deletes orphans and unused tags', function () {
    $kept = Post::create();
    $kept->attachTags(['kept']);
    $gone = Post::create();
    $gone->attachTags(['orphaned']);
    Tag::findOrCreate('unused');
    Post::query()->whereKey($gone->getKey())->delete();

    $this->assertSame(0, Artisan::call('tags:prune'));
    $this->assertStringContainsString('1 taggings of missing', Artisan::output());
    $this->assertSame(2, Taggable::query()->count());
    $this->assertSame(3, Tag::query()->count());

    $this->assertSame(0, Artisan::call('tags:prune', ['--orphans' => true, '--apply' => true]));
    $this->assertSame(1, Taggable::query()->count());
    $this->assertSame(3, Tag::query()->count());

    $this->assertSame(0, Artisan::call('tags:prune', ['--apply' => true]));
    $this->assertSame(['kept'], Tag::query()->pluck('name')->all());
});

test('prune skips types that are not models', function () {
    Taggable::query()->toBase()->insert([
        'tag_id' => Tag::findOrCreate('a')->getKey(),
        'taggable_type' => 'Missing\\Model',
        'taggable_id' => 1,
        'position' => 1,
    ]);

    $this->assertSame(0, Artisan::call('tags:prune', ['--orphans' => true, '--apply' => true]));
    $this->assertStringContainsString('Missing\\Model', Artisan::output());
    $this->assertSame(1, Taggable::query()->count());
});

test('prune deletes every unused tag over many chunks', function () {
    Tag::withoutTagEvents(function (): void {
        Tag::bulkCreate(array_map(function (int $i): string {
            return 'unused '.$i;
        }, range(1, 450)));
    });
    Post::create()->attachTag('kept');

    $this->assertSame(0, Artisan::call('tags:prune', ['--unused' => true, '--apply' => true]));
    $this->assertStringContainsString('Deleted 450 unused tags', Artisan::output());
    $this->assertSame(['kept'], Tag::query()->pluck('name')->all());
});
