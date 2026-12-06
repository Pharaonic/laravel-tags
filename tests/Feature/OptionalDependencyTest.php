<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Tests\Feature;

use Pharaonic\Laravel\Tags\Tests\TestCase;
use Symfony\Component\Process\Process;

/**
 * Laravel Translatable is a development dependency only: tagging works in a
 * process that cannot load any of its classes.
 */
class OptionalDependencyTest extends TestCase
{
    public function test_tagging_works_without_laravel_translatable(): void
    {
        $env = [];

        foreach (['TAGS_DB', 'TAGS_DB_HOST', 'TAGS_DB_PORT', 'TAGS_DB_DATABASE', 'TAGS_DB_USERNAME', 'TAGS_DB_PASSWORD'] as $name) {
            $value = getenv($name);

            if (is_string($value) && $value !== '') {
                $env[$name] = $value;
            }
        }

        $process = new Process([PHP_BINARY, '-d', 'display_errors=stderr', __DIR__.'/../Concurrency/without-translatable.php'], null, $env, null, 60);
        $process->run();

        $this->assertSame('ok', trim($process->getOutput()), $process->getErrorOutput());
    }
}
