<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Tests\Concerns;

use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Tests\Fixtures\TranslatedTag;

/**
 * A tag model that translates its name with Laravel Translatable.
 */
trait UsesTranslatedTags
{
    protected function configure($config): void
    {
        $config->set('pharaonic.tags.models.tag', TranslatedTag::class);
        $config->set('app.locale', 'en');
        $config->set('app.fallback_locale', 'en');
    }
}
