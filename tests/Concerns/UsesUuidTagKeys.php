<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Tests\Concerns;

/**
 * UUID keys for tags.
 */
trait UsesUuidTagKeys
{
    protected function configure($config): void
    {
        $config->set('pharaonic.tags.tag_key_type', 'uuid');
    }
}
