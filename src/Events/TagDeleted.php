<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Events;

use Pharaonic\Laravel\Tags\Models\Tag;

/**
 * A tag was deleted, with its names and taggings: Tag::delete() or
 * Tag::deleteIfUnused(). A merge announces itself with TagsMerged instead.
 * Dispatched after the outermost transaction commits.
 */
final class TagDeleted
{
    public function __construct(public Tag $tag)
    {
    }
}
