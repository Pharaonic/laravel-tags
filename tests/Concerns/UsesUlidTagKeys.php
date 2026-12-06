<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Tests\Concerns;

/**
 * ULID keys for tags.
 */
trait UsesUlidTagKeys
{
    protected function configure($config): void
    {
        $config->set('pharaonic.tags.tag_key_type', 'ulid');
    }
}
