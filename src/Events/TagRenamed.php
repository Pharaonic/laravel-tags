<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Events;

use Pharaonic\Laravel\Tags\Models\Tag;

/**
 * A tag's name changed: Tag::rename(), or saving a Tag whose name changed.
 * Translations of the name announce themselves through Laravel Translatable's
 * own events. Dispatched after the outermost transaction commits.
 */
final class TagRenamed
{
    public function __construct(public Tag $tag, public string $previousName)
    {
    }
}
