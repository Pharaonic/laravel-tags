<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Events;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Pharaonic\Laravel\Tags\Models\Tag;

/**
 * A model received tags it did not have: attachTag(), attachTags() or
 * Tag::bulkAttach() (once per model that received tags). $tags holds only the
 * new tags; a call that changed only metadata dispatches nothing. Dispatched
 * after the outermost transaction commits.
 */
final class TagsAttached
{
    /**
     * @param  Collection<int, Tag>  $tags
     */
    public function __construct(public Model $model, public Collection $tags)
    {
    }
}
