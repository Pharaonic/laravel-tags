<?php

declare(strict_types=1);

/*
 * Tags models with Laravel Translatable unavailable: its classes cannot be
 * loaded, and its provider is not registered. Prints "ok" or the failure.
 */

use Pharaonic\Laravel\Sluggable\SluggableServiceProvider;
use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\TagsServiceProvider;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Post;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Schema;
use Pharaonic\Laravel\Tags\Tests\TestCase;

$loader = require __DIR__.'/../../vendor/autoload.php';

// Remove the package from the class map and refuse to load it at all.
$loader->setClassMapAuthoritative(false);
$map = $loader->getClassMap();
$blocked = [];

foreach (array_keys($map) as $class) {
    if (strpos($class, 'Pharaonic\\Laravel\\Translatable\\') === 0) {
        $blocked[] = $class;
    }
}

$loader->addClassMap(array_fill_keys($blocked, '/nonexistent'));
$loader->setPsr4('Pharaonic\\Laravel\\Translatable\\', []);
spl_autoload_register(static function (string $class): void {
    if (strpos($class, 'Pharaonic\\Laravel\\Translatable\\') === 0) {
        fwrite(STDOUT, 'loaded '.$class);
        exit(1);
    }
}, true, true);

$app = (new class('without') extends TestCase
{
    protected function getPackageProviders($app)
    {
        return [SluggableServiceProvider::class, TagsServiceProvider::class];
    }
})->createApplication();

$app->make(Illuminate\Contracts\Console\Kernel::class)->call('migrate:fresh');
Schema::create();

$post = Post::create();
$post->attachTags(['Programming', 'php']);
$tag = Tag::findOrCreate('programming');
$tag->addAlias('coding');
$tag->rename('Software Programming', true);

$ok = $post->fresh()->tags->pluck('name')->all() === ['Software Programming', 'php']
    && Tag::findByName('coding') !== null
    && Tag::query()->search('prog')->count() === 1
    && $post->hasTag('PROGRAMMING');

echo $ok ? 'ok' : 'unexpected result';
