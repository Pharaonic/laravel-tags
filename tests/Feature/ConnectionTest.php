<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Tests\Fixtures\OtherConnectionPost;
use Pharaonic\Laravel\Tags\Tests\TestCase;
use RuntimeException;

class ConnectionTest extends TestCase
{
    protected function configure($config): void
    {
        $config->set('database.connections.other', self::connection());
        $config->set('pharaonic.tags.connection', 'other');
    }

    protected function freshDatabase(): void
    {
        parent::freshDatabase();

        $schema = DB::connection('other')->getSchemaBuilder();

        // On MySQL, MariaDB and PostgreSQL both connections open the same database.
        if (! $schema->hasTable('posts')) {
            $schema->create('posts', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('title')->nullable();
                $table->timestamps();
            });
        }
    }

    public function test_the_migrations_create_the_tables_on_the_configured_connection(): void
    {
        $this->assertTrue(DB::connection('other')->getSchemaBuilder()->hasTable('tags'));
        $this->assertTrue(DB::connection('other')->getSchemaBuilder()->hasTable('tag_names'));
        $this->assertTrue(DB::connection('other')->getSchemaBuilder()->hasTable('taggables'));

        if (DB::connection()->getDriverName() === 'sqlite') {
            // Two in-memory SQLite connections are two databases.
            $this->assertFalse(DB::connection()->getSchemaBuilder()->hasTable('tags'));
        }
    }

    public function test_writes_relations_scopes_and_cleanup_use_the_configured_connection(): void
    {
        $post = OtherConnectionPost::create();

        $post->attachTags(['a', 'b']);
        $post->syncTags(['b', 'c']);

        $this->assertSame('other', Tag::query()->getConnection()->getName());
        $this->assertSame(['b', 'c'], OtherConnectionPost::with('tags')->findOrFail($post->getKey())->tags->pluck('name')->all());
        $this->assertSame(1, OtherConnectionPost::withAnyTags(['c'])->count());

        $post->delete();

        $this->assertSame(0, DB::connection('other')->table('taggables')->count());
        $this->assertSame(3, Tag::query()->count());
    }

    public function test_a_rollback_on_the_configured_connection_undoes_the_tagging(): void
    {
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
    }
}
