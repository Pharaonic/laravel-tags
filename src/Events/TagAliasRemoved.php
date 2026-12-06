<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Events;

use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Models\TagName;

/**
 * An alias was removed from a tag by Tag::removeAlias(). Dispatched after the
 * outermost transaction commits.
 */
final class TagAliasRemoved
{
    public function __construct(public Tag $tag, public TagName $alias)
    {
    }
}
