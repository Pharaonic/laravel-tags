<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Tests\Concerns;

/**
 * The "uuid" key type for tagged models.
 */
trait UsesUuidTaggableKeys
{
    protected function configure($config): void
    {
        $config->set('pharaonic.tags.key_type', 'uuid');
    }
}
