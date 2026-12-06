<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Tests\Concerns;

/**
 * The "string" key type for tagged models.
 */
trait UsesStringTaggableKeys
{
    protected function configure($config): void
    {
        $config->set('pharaonic.tags.key_type', 'string');
    }
}
