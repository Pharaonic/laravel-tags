<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\ServiceProvider;
use Pharaonic\Laravel\Tags\Support\MessageFormatter;
use Pharaonic\Laravel\Tags\TagsServiceProvider;
use Pharaonic\Laravel\Tags\Tests\TestCase;
use RuntimeException;

class PackageTest extends TestCase
{
    public function test_the_configuration_is_merged_under_pharaonic_tags(): void
    {
        $this->assertSame('integer', config('pharaonic.tags.key_type'));
        $this->assertTrue(config('pharaonic.tags.policy.auto_create'));
    }

    public function test_publishable_groups(): void
    {
        foreach (['tags-config', 'tags-migrations', 'tags-translations', 'laravel-tags', 'pharaonic'] as $tag) {
            $this->assertNotEmpty(ServiceProvider::pathsToPublish(TagsServiceProvider::class, $tag), $tag);
        }

        $config = ServiceProvider::pathsToPublish(TagsServiceProvider::class, 'tags-config');
        $this->assertStringEndsWith('config'.DIRECTORY_SEPARATOR.'pharaonic'.DIRECTORY_SEPARATOR.'tags.php', (string) array_values($config)[0]);
    }

    public function test_the_migration_refuses_existing_tables(): void
    {
        if (! class_exists(\CreatePharaonicTagsTable::class, false)) {
            require __DIR__.'/../../database/migrations/2026_12_05_000001_create_pharaonic_tags_table.php';
        }

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('[tags] already exists');

        (new \CreatePharaonicTagsTable)->up();
    }

    public function test_the_migration_rolls_back(): void
    {
        $this->assertSame(0, Artisan::call('migrate:rollback'));
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('tags'));
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('tag_names'));
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('taggables'));
    }

    public function test_messages_are_translated(): void
    {
        app()->setLocale('ar');

        $this->assertSame('لا يمكن دمج الوسم في نفسه.', MessageFormatter::format('merge_self'));

        app()->setLocale('fr');

        $this->assertSame('A tag cannot be merged into itself.', MessageFormatter::format('merge_self'));
    }

    public function test_english_and_arabic_have_the_same_messages(): void
    {
        $en = require __DIR__.'/../../resources/lang/en/messages.php';
        $ar = require __DIR__.'/../../resources/lang/ar/messages.php';

        $this->assertSame(array_keys($en), array_keys($ar));
    }
}
