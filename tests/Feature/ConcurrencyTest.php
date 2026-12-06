<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Tests\Feature;

use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Models\Taggable;
use Pharaonic\Laravel\Tags\Models\TagName;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Post;
use Pharaonic\Laravel\Tags\Tests\TestCase;
use Symfony\Component\Process\Process;

/**
 * Separate PHP processes, each with its own connection, act at the same
 * moment. On SQLite the database file serializes the writes; on MySQL,
 * MariaDB and PostgreSQL (TAGS_DB) they run in parallel.
 */
class ConcurrencyTest extends TestCase
{
    private const WORKERS = 8;

    /** @var array<string, string> */
    private array $env = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Every row the test makes goes to a database the workers can open.
        $this->env = $this->useSharedDatabase();
    }

    public function test_simultaneous_creation_of_one_name_makes_one_tag(): void
    {
        $results = $this->race(function (int $i): array {
            return ['create', $i % 2 === 0 ? 'Concurrent Tag' : 'concurrent  TAG'];
        });

        $this->assertCount(1, array_unique($results));
        $this->assertSame(1, Tag::query()->count());
        $this->assertSame(1, TagName::query()->count());
        $this->assertSame('key:'.Tag::query()->value('id'), $results[0]);
    }

    public function test_simultaneous_attachments_make_one_tagging(): void
    {
        $post = Post::create();

        $results = $this->race(function () use ($post): array {
            return ['attach', (string) $post->getKey(), 'shared'];
        });

        $this->assertCount(1, array_unique($results));
        $this->assertSame(1, Tag::query()->count());
        $this->assertSame(1, Taggable::query()->count());
    }

    public function test_simultaneous_syncs_leave_one_of_the_requested_sets(): void
    {
        $post = Post::create();
        $post->attachTags(['start']);

        $this->race(function (int $i) use ($post): array {
            return ['sync', (string) $post->getKey(), 'set '.$i.' a', 'set '.$i.' b', 'common'];
        });

        // One worker's set wins whole: never a mix of two sets.
        $names = $post->fresh()->tags->pluck('name')->sort()->values()->all();
        $this->assertCount(3, $names);
        $this->assertSame('common', $names[0]);
        $this->assertMatchesRegularExpression('/^set \d a$/', $names[1]);
        $this->assertSame(substr($names[1], 0, 5).' b', $names[2]);
        $this->assertSame(3, Taggable::query()->count());
    }

    public function test_simultaneous_merges_of_one_tag_merge_it_once(): void
    {
        $source = Tag::findOrCreate('source');
        $target = Tag::findOrCreate('target');
        $posts = [];

        for ($i = 0; $i < 4; $i++) {
            $posts[] = $post = Post::create();
            $post->attachTag($source);
        }

        $posts[0]->attachTag($target);

        $results = $this->race(function () use ($source, $target): array {
            return ['merge', (string) $source->getKey(), (string) $target->getKey()];
        });

        $this->assertSame(1, count(array_keys($results, 'merged', true)));
        $this->assertSame(self::WORKERS - 1, count(array_keys($results, 'missing', true)));
        $this->assertSame(['target'], Tag::query()->pluck('name')->all());
        $this->assertSame(4, Taggable::query()->count());
        $this->assertTrue($target->is(Tag::findByName('source')));
    }

    public function test_attachments_racing_a_merge_end_on_the_target(): void
    {
        $source = Tag::findOrCreate('source');
        $target = Tag::findOrCreate('target');
        $posts = [];

        for ($i = 0; $i < self::WORKERS - 1; $i++) {
            $posts[] = Post::create();
        }

        $results = $this->race(function (int $i) use ($source, $target, $posts): array {
            return $i === 0
                ? ['merge', (string) $source->getKey(), (string) $target->getKey()]
                : ['attach', (string) $posts[$i - 1]->getKey(), 'source'];
        });

        $this->assertSame('merged', $results[0]);
        $this->assertSame(['target'], Tag::query()->pluck('name')->all());
        $this->assertSame(self::WORKERS - 1, Taggable::query()->where('tag_id', $target->getKey())->count());
        $this->assertSame(self::WORKERS - 1, Taggable::query()->count());
    }

    /**
     * Run WORKERS processes together; each gets its arguments from $arguments.
     *
     * @param  callable(int): list<string>  $arguments
     * @return list<string>
     */
    private function race(callable $arguments): array
    {
        $start = (string) (microtime(true) + 3);
        $processes = [];

        for ($i = 0; $i < self::WORKERS; $i++) {
            $args = $arguments($i);
            $action = array_shift($args);
            $process = new Process(
                array_merge([PHP_BINARY, '-d', 'display_errors=stderr', __DIR__.'/../Concurrency/worker.php', $action, $start], $args),
                null,
                $this->env,
                null,
                60
            );
            $process->start();
            $processes[] = $process;
        }

        $results = [];

        foreach ($processes as $process) {
            $process->wait();
            $this->assertTrue($process->isSuccessful(), $process->getErrorOutput().$process->getOutput());
            $results[] = trim($process->getOutput());
        }

        return $results;
    }
}
