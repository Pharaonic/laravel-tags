<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Events;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Pharaonic\Laravel\Tags\Models\Tag;

/**
 * A sync changed a model's tags: syncTags() or Tag::bulkSync() (once per
 * model that changed). A sync dispatches this event alone, never TagsAttached
 * or TagsDetached. $updated holds the kept tags whose metadata changed.
 * Dispatched after the outermost transaction commits.
 */
final class TagsSynced
{
    /**
     * @param  Collection<int, Tag>  $attached
     * @param  Collection<int, Tag>  $detached
     * @param  Collection<int, Tag>  $updated
     */
    public function __construct(
        public Model $model,
        public Collection $attached,
        public Collection $detached,
        public Collection $updated
    ) {
    }
}
