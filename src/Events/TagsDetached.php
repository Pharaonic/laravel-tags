<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Events;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Pharaonic\Laravel\Tags\Models\Tag;

/**
 * A model lost tags: detachTag(), detachTags(), clearTags() or
 * Tag::bulkDetach() (once per model that lost tags). Not dispatched for the
 * cleanup that follows deleting a tagged model or a tag. Dispatched after the
 * outermost transaction commits.
 */
final class TagsDetached
{
    /**
     * @param  Collection<int, Tag>  $tags
     */
    public function __construct(public Model $model, public Collection $tags)
    {
    }
}
