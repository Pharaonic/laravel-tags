<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Support\ConnectionInspector;
use Pharaonic\Laravel\Tags\Support\MessageFormatter;
use Pharaonic\Laravel\Tags\Support\ModelResolver;
use Pharaonic\Laravel\Tags\Support\TypedResults;

/**
 * Delete what nothing uses: taggings of models that no longer exist (left by
 * mass deletes, which fire no model events) and tags no model has. A dry run
 * unless --apply is given.
 */
final class PruneTagsCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'tags:prune
        {--orphans : Delete the taggings of models that no longer exist}
        {--unused : Delete the tags no model has}
        {--apply : Delete; without it the command only reports}';

    /**
     * @var string
     */
    protected $description = 'Delete orphaned taggings and unused tags';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $orphans = (bool) $this->option('orphans');
        $unused = (bool) $this->option('unused');

        if (! $orphans && ! $unused) {
            $orphans = $unused = true;
        }

        if (! $apply) {
            $this->line(MessageFormatter::format('command_dry_run'));
        }

        if ($orphans) {
            $this->pruneOrphans($apply);
        }

        if ($unused) {
            $this->pruneUnused($apply);
        }

        return 0;
    }

    private function pruneOrphans(bool $apply): void
    {
        $links = ModelResolver::taggable();
        $table = $links->getTable();
        $types = $links->newQuery()->toBase()->distinct()->orderBy('taggable_type')->pluck('taggable_type');

        foreach ($types as $type) {
            $type = is_scalar($type) ? (string) $type : '';
            $class = Relation::getMorphedModel($type) ?? $type;

            if (! class_exists($class) || ! is_a($class, Model::class, true)) {
                $this->warn(MessageFormatter::format('prune_unknown_type', ['type' => $type]));

                continue;
            }

            $model = new $class;

            if (ConnectionInspector::name($model->getConnection()) !== ConnectionInspector::name($links->getConnection())) {
                $this->warn(MessageFormatter::format('prune_other_connection', ['type' => $type]));

                continue;
            }

            $query = $links->newQuery()->toBase()
                ->where($table.'.taggable_type', $type)
                ->whereNotExists(function (QueryBuilder $exists) use ($model, $table): void {
                    $exists->from($model->getTable());

                    if (ConnectionInspector::castsKeys($exists->getConnection())) {
                        $grammar = $exists->getGrammar();
                        // Identifiers wrapped by the grammar; the key is compared as the stored string.
                        /** @var literal-string&non-falsy-string $sql */
                        $sql = ConnectionInspector::keyAsString($exists->getConnection(), $grammar->wrap($model->getQualifiedKeyName())).' = '.$grammar->wrap($table.'.taggable_id');
                        $exists->whereRaw($sql);
                    } else {
                        $exists->whereColumn($model->getQualifiedKeyName(), '=', $table.'.taggable_id');
                    }
                });

            $count = $apply ? (clone $query)->delete() : $query->count();

            $this->line(MessageFormatter::format($apply ? 'prune_orphans_deleted' : 'prune_orphans_found', [
                'count' => $count,
                'type' => $type,
            ]));
        }
    }

    private function pruneUnused(bool $apply): void
    {
        $count = 0;

        Tag::withoutTagEvents(function () use ($apply, &$count): void {
            $key = ModelResolver::tag()->getKeyName();

            // By key, not by page: deleting rows would shift the pages.
            ModelResolver::tagQuery()
                ->doesntHave('taggables')
                ->chunkById(200, function (\Illuminate\Support\Collection $tags) use ($apply, &$count): void {
                    foreach ($tags->all() as $tag) {
                        $tag = TypedResults::instance($tag, Tag::class);

                        if (! $apply || $tag->deleteIfUnused()) {
                            $count++;
                        }
                    }
                }, $key);
        });

        $this->line(MessageFormatter::format($apply ? 'prune_unused_deleted' : 'prune_unused_found', ['count' => $count]));
    }
}
