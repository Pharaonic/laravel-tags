<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Events;

use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Models\TagName;

/**
 * An alias was added to a tag by Tag::addAlias(), or by Tag::rename() keeping
 * the old name. Not dispatched when the tag already had the alias. Dispatched
 * after the outermost transaction commits.
 */
final class TagAliasAdded
{
    public function __construct(public Tag $tag, public TagName $alias)
    {
    }
}
