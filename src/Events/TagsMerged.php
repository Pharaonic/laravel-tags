<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Events;

use Pharaonic\Laravel\Tags\Models\Tag;

/**
 * A tag was merged into another by Tag::mergeInto(). $source no longer
 * exists; $movedTaggings counts the taggings that moved to $target (the
 * models that already had $target are not counted). Dispatched after the
 * outermost transaction commits.
 */
final class TagsMerged
{
    public function __construct(
        public Tag $source,
        public Tag $target,
        public int $movedTaggings,
        public bool $keptNameAsAlias
    ) {
    }
}
