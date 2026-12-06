<?php

declare(strict_types=1);

/*
 * One worker of ConcurrencyTest: boots the package, waits for the shared
 * start time, runs one action and prints its result on one line.
 *
 * Usage: php worker.php <action> <start time> [arguments...]
 */

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Tests\Concurrency\WorkerApplication;
use Pharaonic\Laravel\Tags\Tests\Fixtures\Post;

require __DIR__.'/../../vendor/autoload.php';

$arguments = array_slice($argv, 1);
$action = (string) array_shift($arguments);
$start = (float) array_shift($arguments);

$app = (new WorkerApplication('worker'))->createApplication();

$post = isset($arguments[0]) && $action !== 'create' ? Post::query()->findOrFail($arguments[0]) : null;

if ($start > microtime(true)) {
    time_sleep_until($start);
}

try {
    switch ($action) {
        case 'create':
            echo 'key:'.Tag::findOrCreate((string) $arguments[0])->getKey();

            break;
        case 'attach':
            assert($post instanceof Post);
            echo 'key:'.$post->attachTag((string) $arguments[1])->getKey();

            break;
        case 'sync':
            assert($post instanceof Post);
            $post->syncTags(array_slice($arguments, 1));
            echo 'ok';

            break;
        case 'merge':
            $source = Tag::query()->findOrFail($arguments[0]);
            $target = Tag::query()->findOrFail($arguments[1]);
            $source->mergeInto($target, true);
            echo 'merged';

            break;
        default:
            throw new InvalidArgumentException('Unknown action '.$action);
    }
} catch (ModelNotFoundException $exception) {
    echo 'missing';
} catch (Throwable $exception) {
    // Anything else fails the worker, so the test sees it.
    fwrite(STDERR, get_class($exception).': '.$exception->getMessage());
    exit(1);
}
