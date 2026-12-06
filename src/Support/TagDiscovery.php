<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\Config;
use Pharaonic\Laravel\Tags\Models\Tag;

/**
 * Search, suggestions and related tags and models, in plain SQL that runs on
 * SQLite, MySQL, MariaDB and PostgreSQL.
 *
 * @internal
 */
final class TagDiscovery
{
    /**
     * Limit a tags query to tags with a name, translation, alias or slug that
     * contains the term, and order it: exact names first, then names that
     * start with the term, then by name and key.
     *
     * @param  Builder<Tag>  $query  a query on the tag model
     */
    public static function search(Builder $query, string $term, ?string $type, ?string $locale): void
    {
        $normalized = ModelResolver::normalizer()->normalize($term);

        if ($normalized === '') {
            $query->whereRaw('0 = 1');

            return;
        }

        $tag = TypedResults::model($query);
        $typeColumn = TagTypes::scope($type);

        if ($typeColumn !== null) {
            $query->where($tag->qualifyColumn('type'), $typeColumn);
        }

        $contains = '%'.self::escape($normalized).'%';
        $slug = '%'.self::escape(str_replace(' ', self::slugSeparator(), $normalized)).'%';
        $slugColumn = $query->getQuery()->getGrammar()->wrap($tag->qualifyColumn('slug'));

        $query->where(function (Builder $query) use ($tag, $contains, $locale, $slug, $slugColumn): void {
            $query->whereExists(function (QueryBuilder $names) use ($tag, $contains, $locale): void {
                self::names($names, $tag, $locale)->whereRaw(self::like($names, 'normalized'), [$contains]);
            });

            // The slug column of a tag whose slug is translated is empty.
            /** @var literal-string&non-falsy-string $sql */
            $sql = $slugColumn." like ? escape '!'";
            $query->orWhereRaw($sql, [$slug]);
        });

        self::orderByRelevance($query, $tag, $normalized, $locale);
        $query->orderBy($tag->qualifyColumn('name'))->orderBy($tag->getQualifiedKeyName());
    }

    /**
     * Tags whose name, translation or alias starts with the term, exact names
     * first, then the most used, then by name.
     *
     * @return Collection<int, Tag>
     */
    public static function suggest(string $term, int $limit, ?string $type, ?string $locale): Collection
    {
        $normalized = ModelResolver::normalizer()->normalize($term);
        $query = ModelResolver::tag()->newQuery();
        $tag = TypedResults::model($query);

        if ($normalized === '' || $limit < 1) {
            return new Collection;
        }

        $typeColumn = TagTypes::scope($type);

        if ($typeColumn !== null) {
            $query->where($tag->qualifyColumn('type'), $typeColumn);
        }

        $prefix = self::escape($normalized).'%';

        // Through the names' (type, normalized) index, not a check per tag.
        $query->whereIn($tag->getQualifiedKeyName(), function (QueryBuilder $names) use ($typeColumn, $prefix, $locale): void {
            $table = ModelResolver::tagName()->getTable();

            $names->from($table)->select($table.'.tag_id');

            if ($typeColumn !== null) {
                $names->where($table.'.type', $typeColumn);
            }

            if ($locale !== null && $locale !== '') {
                $names->whereIn($table.'.locale', [$locale, '']);
            }

            $names->whereRaw(self::like($names, 'normalized'), [$prefix]);
        });

        $query->select($tag->qualifyColumn('*'));
        $query->withCount('taggables');
        self::orderByRelevance($query, $tag, $normalized, $locale, false);

        $query->orderByDesc('taggables_count');
        $query->orderBy($tag->qualifyColumn('name'));
        $query->orderBy($tag->getQualifiedKeyName());
        $query->limit($limit);

        return new Collection(TypedResults::get($query, Tag::class));
    }

    /**
     * The tags that share models with the tag, the most shared first, with a
     * `cooccurrences` column.
     *
     * @param  class-string<Model>|null  $modelClass
     * @return Builder<Tag>
     */
    public static function relatedTags(Tag $tag, ?string $modelClass): Builder
    {
        $links = ModelResolver::taggable();
        $table = $links->getTable();

        $pairs = $links->newQuery()->toBase()
            ->from($table.' as mine')
            ->join($table.' as theirs', function (JoinClause $join): void {
                $join->on('theirs.taggable_type', '=', 'mine.taggable_type')
                    ->on('theirs.taggable_id', '=', 'mine.taggable_id');
            })
            ->where('mine.tag_id', $tag->getKey())
            ->where('theirs.tag_id', '<>', $tag->getKey())
            ->groupBy('theirs.tag_id')
            ->select(['theirs.tag_id', new Expression('count(*) as cooccurrences')]);

        if ($modelClass !== null) {
            $pairs->where('mine.taggable_type', (new $modelClass)->getMorphClass());
        }

        $query = $tag->newQuery();
        $related = TypedResults::model($query);

        $query->joinSub($pairs, 'related_tags', 'related_tags.tag_id', '=', $related->getQualifiedKeyName());
        $query->select([$related->qualifyColumn('*'), 'related_tags.cooccurrences']);
        $query->orderByDesc('related_tags.cooccurrences');
        $query->orderBy($related->qualifyColumn('name'));
        $query->orderBy($related->getQualifiedKeyName());

        return $query;
    }

    /**
     * Models of the model's class that share tags with it, the most shared
     * first, with a `shared_tags_count` column; with $similarity also a
     * `similarity` column, the Jaccard index of the two tag sets (shared tags
     * divided by the tags either model has), and ordered by it first.
     *
     * @template TModel of Model
     *
     * @param  TModel  $model
     * @return Builder<TModel>
     */
    public static function relatedModels(Model $model, ?string $type, bool $similarity): Builder
    {
        [$morphType, $key] = TaggableLinks::morph($model);
        $links = ModelResolver::taggable();
        $table = $links->getTable();
        $tag = ModelResolver::tag();
        $typeColumn = TagTypes::scope($type);

        $mine = $links->newQuery()->toBase()
            ->from($table.' as mine')
            ->join($tag->getTable().' as tags', 'tags.'.$tag->getKeyName(), '=', 'mine.tag_id')
            ->where('mine.taggable_type', $morphType)
            ->where('mine.taggable_id', $key)
            ->select('mine.tag_id');

        if ($typeColumn !== null) {
            $mine->where('tags.type', $typeColumn);
        }

        $shared = $links->newQuery()->toBase()
            ->from($table.' as theirs')
            ->where('theirs.taggable_type', $morphType)
            ->where('theirs.taggable_id', '<>', $key)
            ->whereIn('theirs.tag_id', $mine)
            ->groupBy('theirs.taggable_id')
            ->select(['theirs.taggable_id', new Expression('count(*) as shared_tags_count')]);

        $query = $model->newQuery();
        $connection = $query->getQuery()->getConnection();
        $castsKeys = ConnectionInspector::castsKeys($connection);
        $grammar = $query->getQuery()->getGrammar();
        $modelKey = $model->getQualifiedKeyName();

        $query->joinSub($shared, 'related_tags', function (JoinClause $join) use ($castsKeys, $connection, $grammar, $modelKey): void {
            if ($castsKeys) {
                // Identifiers wrapped by the grammar; the key is compared as the stored string.
                /** @var literal-string&non-falsy-string $sql */
                $sql = ConnectionInspector::keyAsString($connection, $grammar->wrap($modelKey)).' = '.$grammar->wrap('related_tags.taggable_id');
                $join->whereRaw($sql);
            } else {
                $join->on($modelKey, '=', 'related_tags.taggable_id');
            }
        });

        $query->select([$model->qualifyColumn('*'), 'related_tags.shared_tags_count']);

        if ($similarity) {
            $count = (clone $mine)->count();

            $totals = $links->newQuery()->toBase()
                ->from($table.' as every')
                ->join($tag->getTable().' as every_tags', 'every_tags.'.$tag->getKeyName(), '=', 'every.tag_id')
                ->where('every.taggable_type', $morphType)
                ->groupBy('every.taggable_id')
                ->select(['every.taggable_id', new Expression('count(*) as tags_count')]);

            // Only the models that share a tag with this one.
            $candidates = $links->newQuery()->toBase()
                ->from($table.' as candidates')
                ->where('candidates.taggable_type', $morphType)
                ->whereIn('candidates.tag_id', clone $mine)
                ->select('candidates.taggable_id');

            $totals->whereIn('every.taggable_id', $candidates);

            if ($typeColumn !== null) {
                $totals->where('every_tags.type', $typeColumn);
            }

            $query->joinSub($totals, 'related_totals', 'related_totals.taggable_id', '=', 'related_tags.taggable_id');

            // A count and identifiers the grammar wrapped; the model's own count is a binding.
            /** @var literal-string&non-falsy-string $sql */
            $sql = $grammar->wrap('related_tags.shared_tags_count').' * 1.0 / (? + '.$grammar->wrap('related_totals.tags_count')
                .' - '.$grammar->wrap('related_tags.shared_tags_count').') as '.$grammar->wrap('similarity');

            $query->selectRaw($sql, [$count])->orderByDesc('similarity');
        }

        $query->orderByDesc('related_tags.shared_tags_count');
        $query->orderBy($modelKey);

        return $query;
    }

    /**
     * Order exact names first, then (with $prefixes) names that start with
     * the term, then the rest.
     *
     * @param  Builder<Tag>  $query
     */
    private static function orderByRelevance(Builder $query, Model $tag, string $normalized, ?string $locale, bool $prefixes = true): void
    {
        $base = $query->getQuery();

        $exact = ModelResolver::tagName()->newQuery()->toBase();
        self::names($exact, $tag, $locale)->where('normalized', $normalized);

        $sql = 'case when exists ('.$exact->toSql().') then 0';
        $bindings = $exact->getBindings();

        if ($prefixes) {
            $prefix = ModelResolver::tagName()->newQuery()->toBase();
            self::names($prefix, $tag, $locale)->whereRaw(self::like($prefix, 'normalized'), [self::escape($normalized).'%']);

            $sql .= ' when exists ('.$prefix->toSql().') then 1';
            $bindings = array_merge($bindings, $prefix->getBindings());
        }

        // Subqueries built by the query builder; their values stay bindings.
        /** @var literal-string&non-falsy-string $sql */
        $sql .= ' else 2 end';

        $base->orderByRaw($sql, $bindings);
    }

    /**
     * The tag_names rows of the outer query's tag, in the locale and the
     * names of every locale.
     */
    private static function names(QueryBuilder $names, Model $tag, ?string $locale): QueryBuilder
    {
        $table = ModelResolver::tagName()->getTable();

        $names->from($table)
            ->select(new Expression('1'))
            ->whereColumn($table.'.tag_id', $tag->getQualifiedKeyName());

        if ($locale !== null && $locale !== '') {
            $names->whereIn($table.'.locale', [$locale, '']);
        }

        return $names;
    }

    /**
     * @return literal-string&non-falsy-string
     */
    private static function like(QueryBuilder $query, string $column): string
    {
        // The column is wrapped by the grammar; the pattern is a binding.
        /** @var literal-string&non-falsy-string $sql */
        $sql = $query->getGrammar()->wrap(ModelResolver::tagName()->getTable().'.'.$column)." like ? escape '!'";

        return $sql;
    }

    /**
     * The slug separator: the tags' Sluggable option, else Sluggable's default.
     */
    private static function slugSeparator(): string
    {
        foreach (['pharaonic.tags.slug.separator', 'pharaonic.sluggable.separator'] as $key) {
            $separator = Config::get($key);

            if (is_string($separator) && $separator !== '') {
                return $separator;
            }
        }

        return '-';
    }

    /**
     * Escape the LIKE wildcards of a term, with "!" as the escape character.
     */
    private static function escape(string $term): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term);
    }
}
