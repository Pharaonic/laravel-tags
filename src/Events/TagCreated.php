<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Events;

use Pharaonic\Laravel\Tags\Models\Tag;

/**
 * A tag was created: by a tagging write that met an unknown name,
 * Tag::findOrCreate(), Tag::bulkCreate(), or saving a new Tag. Dispatched
 * after the outermost transaction commits.
 */
final class TagCreated
{
    public function __construct(public Tag $tag)
    {
    }
}
