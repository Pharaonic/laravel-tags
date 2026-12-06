<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Tests\Concerns;

use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Tests\Fixtures\CustomTag;
use Pharaonic\Laravel\Tags\Tests\Fixtures\HashtagNormalizer;

/**
 * A custom tag model, custom table names and a custom normalizer.
 */
trait UsesCustomTagSetup
{
    protected function configure($config): void
    {
        $config->set('pharaonic.tags.models.tag', CustomTag::class);
        $config->set('pharaonic.tags.tables', ['tags' => 'labels', 'tag_names' => 'label_names', 'taggables' => 'labelables']);
        $config->set('pharaonic.tags.normalizer', HashtagNormalizer::class);
    }
}
