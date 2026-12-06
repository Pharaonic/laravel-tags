<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Events;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * A model lost tags: detachTag(), detachTags(), clearTags() or
 * Tag::bulkDetach() (once per model that lost tags). Not dispatched for the
 * cleanup that follows deleting a tagged model or a tag. Dispatched after the
 * outermost transaction commits.
 */
final class TagsDetached
{
    public function __construct(public Model $model, public Collection $tags)
    {
    }
}
