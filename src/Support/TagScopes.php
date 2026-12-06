<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\Expression;

/**
 * The query scopes of HasTags. Every scope is an EXISTS or NOT EXISTS
 * subquery on the taggables table, so scopes combine freely, add no joins or
 * duplicate rows to the outer query, and use the unique
 * (taggable_type, taggable_id, tag_id) index.
 *
 * Names are resolved once, when the scope is applied.
 *
 * @internal
 */
final class TagScopes
{
    /**
     * Models with at least one of the tags. An empty list, or tags that do
     * not exist, match no model.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public static function withAny(Builder $query, mixed $tags, ?string $type): void
    {
        $keys = array_merge([], ...self::groups($tags, $type));

        if ($keys === []) {
            $query->whereRaw('0 = 1');

            return;
        }

        $query->whereExists(function (QueryBuilder $links) use ($query, $keys): void {
            self::links($links, TypedResults::model($query))->whereIn(self::table().'.tag_id', $keys);
        });
    }

    /**
     * Models with every one of the tags (for a name of every type, a tag of
     * that name of any type). An empty list matches every model; a tag that
     * does not exist matches none.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public static function withAll(Builder $query, mixed $tags, ?string $type): void
    {
        foreach (self::groups($tags, $type) as $keys) {
            if ($keys === []) {
                $query->whereRaw('0 = 1');

                return;
            }

            $query->whereExists(function (QueryBuilder $links) use ($query, $keys): void {
                self::links($links, TypedResults::model($query))->whereIn(self::table().'.tag_id', $keys);
            });
        }
    }

    /**
     * Models with none of the tags. An empty list, or tags that do not exist,
     * exclude no model.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public static function without(Builder $query, mixed $tags, ?string $type): void
    {
        $keys = array_merge([], ...self::groups($tags, $type));

        if ($keys === []) {
            return;
        }

        $query->whereNotExists(function (QueryBuilder $links) use ($query, $keys): void {
            self::links($links, TypedResults::model($query))->whereIn(self::table().'.tag_id', $keys);
        });
    }

    /**
     * Models without any tag (of the type).
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public static function withoutAny(Builder $query, ?string $type): void
    {
        $typeColumn = TagTypes::scope($type);

        $query->whereNotExists(function (QueryBuilder $links) use ($query, $typeColumn): void {
            self::links($links, TypedResults::model($query));

            $tag = ModelResolver::tag();
            $links->join($tag->getTable(), $tag->getQualifiedKeyName(), '=', self::table().'.tag_id');

            if ($typeColumn !== null) {
                $links->where($tag->qualifyColumn('type'), $typeColumn);
            }
        });
    }

    /**
     * Add a `tags_count` column: how many tags (of the type) each model has.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     */
    public static function withCount(Builder $query, ?string $type): void
    {
        $typeColumn = TagTypes::scope($type);

        $query->withCount(['tags as tags_count' => function (Builder $tags) use ($typeColumn): void {
            if ($typeColumn !== null) {
                $tags->where(TypedResults::model($tags)->qualifyColumn('type'), $typeColumn);
            }
        }]);
    }

    /**
     * The visible tag keys each input matches.
     *
     * @return list<list<int|string>>
     */
    public static function groups(mixed $tags, ?string $type): array
    {
        return TagResolver::resolveGroups(TagResolver::parse($tags), TagTypes::scope($type));
    }

    /**
     * The taggables rows of the outer query's model.
     */
    private static function links(QueryBuilder $links, Model $model): QueryBuilder
    {
        $table = self::table();
        $grammar = $links->getGrammar();

        $links->from($table)
            ->select(new Expression('1'))
            ->where($table.'.taggable_type', $model->getMorphClass());

        if (ConnectionInspector::castsKeys($links->getConnection())) {
            // Identifiers wrapped by the grammar; the key is compared as the stored string.
            /** @var literal-string&non-falsy-string $sql */
            $sql = $grammar->wrap($table.'.taggable_id').' = '.ConnectionInspector::keyAsString($links->getConnection(), $grammar->wrap($model->getQualifiedKeyName()));
            $links->whereRaw($sql);
        } else {
            $links->whereColumn($table.'.taggable_id', '=', $model->getQualifiedKeyName());
        }

        return $links;
    }

    private static function table(): string
    {
        return ModelResolver::taggable()->getTable();
    }
}
