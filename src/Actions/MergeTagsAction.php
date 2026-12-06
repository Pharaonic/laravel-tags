<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Actions;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\JoinClause;
use InvalidArgumentException;
use Pharaonic\Laravel\Tags\Events\TagsMerged;
use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Support\EventSwitch;
use Pharaonic\Laravel\Tags\Support\MessageFormatter;
use Pharaonic\Laravel\Tags\Support\ModelResolver;
use Pharaonic\Laravel\Tags\Support\RowLocker;
use Pharaonic\Laravel\Tags\Support\TagResolver;
use Pharaonic\Laravel\Tags\Support\TagTypes;
use Pharaonic\Laravel\Tags\Support\TransactionRunner;
use Pharaonic\Laravel\Tags\Support\TypedResults;

/**
 * Merge one tag into another, in one transaction.
 *
 * Both tag rows are locked first (in key order), so concurrent attachments to
 * either tag, renames, alias changes and other merges wait for the merge, and
 * an attachment to the source after it fails over to a fresh resolution.
 *
 * Conflict policy: a model that has both tags keeps the target's tagging as
 * it is (position and metadata); the source's tagging of it is dropped. The
 * source's aliases move to the target; its name (and, with Laravel
 * Translatable, the translations of its name) become aliases of the target
 * only with $keepNameAsAlias, and are dropped otherwise. The source's
 * metadata, position, slug and translations are dropped with it.
 *
 * @internal
 */
final class MergeTagsAction
{
    public function handle(Tag $source, Tag $target, bool $keepNameAsAlias): Tag
    {
        if (! $source->exists || ! $target->exists) {
            throw (new ModelNotFoundException)->setModel(get_class($source->exists ? $target : $source));
        }

        if (TagResolver::keyString($source->getKey()) === TagResolver::keyString($target->getKey())) {
            throw new InvalidArgumentException(MessageFormatter::format('merge_self'));
        }

        $connection = $source->getConnection();

        /** @var array{0: Tag, 1: int} $result */
        $result = TransactionRunner::run($connection, function () use ($source, $target, $keepNameAsAlias): array {
            [$from, $into] = $this->lock($source, $target);

            if (TagTypes::of($from) !== TagTypes::of($into)) {
                throw new InvalidArgumentException(MessageFormatter::format('merge_type'));
            }

            $links = ModelResolver::taggable();
            $table = $links->getTable();
            $now = $into->freshTimestampString();

            // Taggings of models that have both tags: the target's stays.
            $duplicates = $links->newQuery()->toBase()
                ->from($table.' as source')
                ->join($table.' as target', function (JoinClause $join): void {
                    $join->on('target.taggable_type', '=', 'source.taggable_type')
                        ->on('target.taggable_id', '=', 'source.taggable_id');
                })
                ->where('source.tag_id', $from->getKey())
                ->where('target.tag_id', $into->getKey())
                ->pluck('source.id')
                ->all();

            foreach (array_chunk($duplicates, 500) as $part) {
                $links->newQuery()->toBase()->whereIn('id', $part)->delete();
            }

            $moved = $links->newQuery()->toBase()
                ->where('tag_id', $from->getKey())
                ->update(['tag_id' => $into->getKey(), 'updated_at' => $now]);

            $names = ModelResolver::tagName()->newQuery()->toBase();

            if ($keepNameAsAlias) {
                (clone $names)->where('tag_id', $from->getKey())
                    ->update(['tag_id' => $into->getKey(), 'is_alias' => true, 'updated_at' => $now]);
            } else {
                (clone $names)->where('tag_id', $from->getKey())->where('is_alias', false)->delete();
                (clone $names)->where('tag_id', $from->getKey())
                    ->update(['tag_id' => $into->getKey(), 'updated_at' => $now]);
            }

            // Through Eloquent, so what the tag model keeps elsewhere (such as
            // its Laravel Translatable translations) goes too; the merge is
            // announced by TagsMerged alone.
            EventSwitch::suppress(static function () use ($from): void {
                $from->delete();
            });

            return [$into, $moved];
        });

        [$into, $moved] = $result;

        $source->exists = false;
        $target->setRawAttributes($into->getAttributes(), true);

        EventSwitch::dispatch($connection, new TagsMerged($source, $target, $moved, $keepNameAsAlias));

        return $target;
    }

    /**
     * Lock both rows in key order and return them fresh, source first. A tag
     * that is gone is not found.
     *
     * @return array{0: Tag, 1: Tag}
     */
    private function lock(Tag $source, Tag $target): array
    {
        $keys = [$source->getKey(), $target->getKey()];
        $query = ModelResolver::tagQuery()->whereKey($keys);
        $query->getQuery()->useWritePdo();
        RowLocker::lock($query->getQuery());

        $query->orderBy($source->getKeyName());
        $rows = TypedResults::tagsByKey($query);

        $from = $rows[TagResolver::keyString($source->getKey())] ?? null;
        $into = $rows[TagResolver::keyString($target->getKey())] ?? null;

        if ($from === null || $into === null) {
            throw (new ModelNotFoundException)->setModel(get_class($source), array_map([TagResolver::class, 'keyString'], $keys));
        }

        return [$from, $into];
    }
}
