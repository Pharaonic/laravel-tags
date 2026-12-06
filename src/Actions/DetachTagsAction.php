<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Actions;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Pharaonic\Laravel\Tags\Events\TagsDetached;
use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Support\EventSwitch;
use Pharaonic\Laravel\Tags\Support\ModelResolver;
use Pharaonic\Laravel\Tags\Support\TaggableLinks;
use Pharaonic\Laravel\Tags\Support\TagResolver;
use Pharaonic\Laravel\Tags\Support\TagTypes;
use Pharaonic\Laravel\Tags\Support\TransactionRunner;
use Pharaonic\Laravel\Tags\Support\TypedResults;

/**
 * Detach tags from models: detachTags(), clearTags() and Tag::bulkDetach().
 *
 * Names resolve in the given type, or in every type with Tag::ANY_TYPE; an
 * unknown name, key or tag detaches nothing. With null tags, every tag of
 * the type (or every tag) is detached. Each chunk of up to 500 models of one
 * class is one transaction.
 *
 * @internal
 */
final class DetachTagsAction
{
    /**
     * @param  list<Model>  $models
     * @param  mixed  $tags  null for every tag in the type
     */
    public function handle(array $models, mixed $tags, ?string $type): int
    {
        $typeColumn = TagTypes::scope($type);
        $keys = null;

        if ($tags !== null) {
            $keys = [];

            foreach (TagResolver::resolveGroups(TagResolver::parse($tags), $typeColumn) as $group) {
                foreach ($group as $key) {
                    $keys[TagResolver::keyString($key)] = true;
                }
            }

            if ($keys === []) {
                return 0;
            }
        }

        $connection = ModelResolver::taggable()->getConnection();
        $removed = 0;

        foreach (TaggableLinks::group($models) as $group) {
            foreach (array_chunk($group, TaggableLinks::CHUNK, true) as $chunk) {
                /** @var array<string, list<int|string>> $detached */
                $detached = TransactionRunner::run($connection, static function () use ($connection, $chunk, $keys, $typeColumn): array {
                    TaggableLinks::lock($connection, $chunk);

                    $ids = [];
                    $detached = [];

                    foreach (TaggableLinks::current($chunk, $typeColumn) as $modelKey => $links) {
                        foreach ($links as $tagKey => $link) {
                            if ($keys === null || isset($keys[(string) $tagKey])) {
                                $ids[] = $link['id'];
                                $detached[(string) $modelKey][] = $link['tag_id'];
                            }
                        }
                    }

                    foreach (array_chunk($ids, TaggableLinks::CHUNK) as $part) {
                        ModelResolver::taggable()->newQuery()->toBase()->whereIn('id', $part)->delete();
                    }

                    return $detached;
                });

                $removed += $this->announce($chunk, $detached);
            }
        }

        return $removed;
    }

    /**
     * Dispatch TagsDetached for each model that lost tags; returns how many it lost.
     *
     * @param  array<string, Model>  $models
     * @param  array<string, list<int|string>>  $detached
     */
    private function announce(array $models, array $detached): int
    {
        if ($detached === []) {
            return 0;
        }

        $all = [];

        foreach ($detached as $keys) {
            foreach ($keys as $key) {
                $all[TagResolver::keyString($key)] = $key;
            }
        }

        $query = ModelResolver::tagQuery();
        $query->whereKey(array_values($all));
        $tags = TypedResults::tagsByKey($query);

        $connection = ModelResolver::taggable()->getConnection();
        $count = 0;

        foreach ($detached as $modelKey => $keys) {
            $model = $models[$modelKey];
            $lost = [];

            foreach ($keys as $key) {
                $tag = $tags[TagResolver::keyString($key)] ?? null;

                if ($tag instanceof Tag) {
                    $lost[] = $tag;
                }
            }

            $count += count($keys);
            $model->unsetRelation('tags');
            EventSwitch::dispatch($connection, new TagsDetached($model, new Collection($lost)));
        }

        return $count;
    }
}
