<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Actions;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Pharaonic\Laravel\Tags\Events\TagsSynced;
use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Support\EventSwitch;
use Pharaonic\Laravel\Tags\Support\MessageFormatter;
use Pharaonic\Laravel\Tags\Support\ModelResolver;
use Pharaonic\Laravel\Tags\Support\TaggableLinks;
use Pharaonic\Laravel\Tags\Support\TagResolver;
use Pharaonic\Laravel\Tags\Support\TagTypes;
use Pharaonic\Laravel\Tags\Support\TransactionRunner;
use Pharaonic\Laravel\Tags\Support\TypedResults;

/**
 * Make the given tags the models' tags within a type: syncTags() and Tag::bulkSync().
 *
 * With a type (null for untyped tags), only tags of that type are attached
 * or detached and every tag given must have that type. With Tag::ANY_TYPE,
 * every tag of the model is in scope, and names resolve as untyped tags.
 * Taggings that stay keep their position; they take the given metadata when
 * it differs. Each chunk of up to 500 models of one class is one transaction.
 *
 * @internal
 */
final class SyncTagsAction
{
    /**
     * @param  list<Model>  $models
     * @param  array<array-key, mixed>|null  $metadata
     * @return array{attached: int, detached: int, updated: int, changes: array<string, array<string, array{attached: Collection<int, Tag>, detached: Collection<int, Tag>, updated: Collection<int, Tag>}>>}
     */
    public function handle(array $models, mixed $tags, ?string $type, ?array $metadata): array
    {
        $items = TagResolver::parse($tags);
        $typeColumn = TagTypes::scope($type);
        $writeType = $type === Tag::ANY_TYPE ? null : $type;
        $encoded = TaggableLinks::encode($metadata);
        $connection = ModelResolver::taggable()->getConnection();
        $totals = ['attached' => 0, 'detached' => 0, 'updated' => 0, 'changes' => []];

        foreach (TaggableLinks::group($models) as $group) {
            $autoCreate = TagResolver::autoCreates(current($group) ?: null);

            foreach (array_chunk($group, TaggableLinks::CHUNK, true) as $chunk) {
                /** @var array<string, array{attached: list<Tag>, detached: list<int|string>, updated: list<Tag>}> $changes */
                $changes = TransactionRunner::run($connection, function () use ($connection, $chunk, $items, $writeType, $typeColumn, $autoCreate, $metadata, $encoded): array {
                    TaggableLinks::lock($connection, $chunk);

                    $tags = $items === [] ? [] : TagResolver::resolveForWrite($items, $writeType, $autoCreate);

                    foreach ($tags as $tag) {
                        if ($typeColumn !== null && TagTypes::of($tag) !== $typeColumn) {
                            throw new InvalidArgumentException(MessageFormatter::format('type_mismatch', [
                                'tag' => TypedResults::string($tag, 'name'),
                                'type' => $typeColumn === TagTypes::UNTYPED ? '-' : $typeColumn,
                            ]));
                        }
                    }

                    return $this->write($chunk, $tags, $typeColumn, $metadata, $encoded);
                });

                $this->announce($chunk, $changes, $totals);
            }
        }

        return $totals;
    }

    /**
     * @param  array<string, Model>  $models
     * @param  list<Tag>  $tags
     * @param  array<array-key, mixed>|null  $metadata
     * @return array<string, array{attached: list<Tag>, detached: list<int|string>, updated: list<Tag>}>
     */
    private function write(array $models, array $tags, ?string $typeColumn, ?array $metadata, ?string $encoded): array
    {
        $current = TaggableLinks::current($models);
        $taggable = ModelResolver::taggable();
        $now = $taggable->freshTimestampString();
        $wanted = [];
        $rows = [];
        $remove = [];
        $changes = [];

        foreach ($tags as $tag) {
            $wanted[TagResolver::keyString($tag->getKey())] = $tag;
        }

        foreach ($models as $key => $model) {
            [$morphType, $morphKey] = TaggableLinks::morph($model);
            $links = $current[$key] ?? [];
            $change = ['attached' => [], 'detached' => [], 'updated' => []];
            $position = 0;

            foreach ($links as $tagKey => $link) {
                $position = max($position, $link['position']);
                $inScope = $typeColumn === null || $link['type'] === $typeColumn;

                if ($inScope && ! isset($wanted[(string) $tagKey])) {
                    $remove[] = $link['id'];
                    $change['detached'][] = $link['tag_id'];

                    continue;
                }

                if (isset($wanted[(string) $tagKey]) && $metadata !== null && ! TaggableLinks::holds($link['metadata'], $metadata)) {
                    $taggable->newQuery()->toBase()->where('id', $link['id'])->update(['metadata' => $encoded, 'updated_at' => $now]);
                    $change['updated'][] = $wanted[(string) $tagKey];
                }
            }

            foreach ($wanted as $tagKey => $tag) {
                if (isset($links[$tagKey])) {
                    continue;
                }

                $rows[] = [
                    'tag_id' => $tag->getKey(),
                    'taggable_type' => $morphType,
                    'taggable_id' => $morphKey,
                    'position' => ++$position,
                    'metadata' => $encoded,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                $change['attached'][] = $tag;
            }

            if ($change['attached'] !== [] || $change['detached'] !== [] || $change['updated'] !== []) {
                $changes[$key] = $change;
            }
        }

        foreach (array_chunk($remove, TaggableLinks::CHUNK) as $part) {
            $taggable->newQuery()->toBase()->whereIn('id', $part)->delete();
        }

        if ($rows !== []) {
            TaggableLinks::insert($rows);
        }

        return $changes;
    }

    /**
     * @param  array<string, Model>  $models
     * @param  array<string, array{attached: list<Tag>, detached: list<int|string>, updated: list<Tag>}>  $changes
     * @param  array{attached: int, detached: int, updated: int, changes: array<string, array<string, array{attached: Collection<int, Tag>, detached: Collection<int, Tag>, updated: Collection<int, Tag>}>>}  $totals
     */
    private function announce(array $models, array $changes, array &$totals): void
    {
        if ($changes === []) {
            return;
        }

        $keys = [];

        foreach ($changes as $change) {
            foreach ($change['detached'] as $key) {
                $keys[TagResolver::keyString($key)] = $key;
            }
        }

        $detachedTags = [];

        if ($keys !== []) {
            $query = ModelResolver::tagQuery();
            $query->whereKey(array_values($keys));
            $detachedTags = TypedResults::tagsByKey($query);
        }

        $connection = ModelResolver::taggable()->getConnection();

        foreach ($changes as $modelKey => $change) {
            $model = $models[$modelKey];
            $detached = [];

            foreach ($change['detached'] as $key) {
                $tag = $detachedTags[TagResolver::keyString($key)] ?? null;

                if ($tag instanceof Tag) {
                    $detached[] = $tag;
                }
            }

            $totals['attached'] += count($change['attached']);
            $totals['detached'] += count($change['detached']);
            $totals['updated'] += count($change['updated']);

            $result = [
                'attached' => new Collection($change['attached']),
                'detached' => new Collection($detached),
                'updated' => new Collection($change['updated']),
            ];

            // By morph type, then key: models of two classes can share a key.
            [$morphType, $morphKey] = TaggableLinks::morph($model);
            $totals['changes'][$morphType][(string) $morphKey] = $result;

            $model->unsetRelation('tags');
            EventSwitch::dispatch($connection, new TagsSynced($model, $result['attached'], $result['detached'], $result['updated']));
        }
    }
}
