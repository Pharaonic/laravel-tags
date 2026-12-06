<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\ServiceProvider;
use Pharaonic\Laravel\Tags\Support\MessageFormatter;
use Pharaonic\Laravel\Tags\TagsServiceProvider;

test('the configuration is merged under pharaonic tags', function () {
    $this->assertSame('integer', config('pharaonic.tags.key_type'));
    $this->assertTrue(config('pharaonic.tags.policy.auto_create'));
});

test('publishable groups', function () {
    foreach (['tags-config', 'tags-migrations', 'tags-translations', 'laravel-tags', 'pharaonic'] as $tag) {
        $this->assertNotEmpty(ServiceProvider::pathsToPublish(TagsServiceProvider::class, $tag), $tag);
    }

    $config = ServiceProvider::pathsToPublish(TagsServiceProvider::class, 'tags-config');
    $this->assertStringEndsWith('config'.DIRECTORY_SEPARATOR.'pharaonic'.DIRECTORY_SEPARATOR.'tags.php', (string) array_values($config)[0]);
});

test('the migration refuses existing tables', function () {
    if (! class_exists(\CreatePharaonicTagsTable::class, false)) {
        require __DIR__.'/../../database/migrations/2026_12_05_000001_create_pharaonic_tags_table.php';
    }

    $this->expectException(RuntimeException::class);
    $this->expectExceptionMessage('[tags] already exists');

    (new \CreatePharaonicTagsTable)->up();
});

test('the migration rolls back', function () {
    $this->assertSame(0, Artisan::call('migrate:rollback'));
    $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('tags'));
    $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('tag_names'));
    $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('taggables'));
});

test('messages are translated', function () {
    app()->setLocale('ar');

    $this->assertSame('لا يمكن دمج الوسم في نفسه.', MessageFormatter::format('merge_self'));

    app()->setLocale('fr');

    $this->assertSame('A tag cannot be merged into itself.', MessageFormatter::format('merge_self'));
});

test('english and arabic have the same messages', function () {
    $en = require __DIR__.'/../../resources/lang/en/messages.php';
    $ar = require __DIR__.'/../../resources/lang/ar/messages.php';

    $this->assertSame(array_keys($en), array_keys($ar));
});
