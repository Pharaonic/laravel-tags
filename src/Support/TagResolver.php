<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Support;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use InvalidArgumentException;
use Pharaonic\Laravel\Tags\Exceptions\RetryableWriteException;
use Pharaonic\Laravel\Tags\Exceptions\TagConflictException;
use Pharaonic\Laravel\Tags\Exceptions\TagPolicyException;
use Pharaonic\Laravel\Tags\Models\Tag;
use Throwable;
use Traversable;

/**
 * Turns what callers pass for tags into tags.
 *
 * A string is always a name, never a key, whatever it looks like ("42", a
 * UUID). An integer is always the key of a tag with integer keys. A Tag is
 * itself. Arrays, collections and other iterables hold any of these. A name
 * resolves through the tag_names table (names, translations and aliases).
 *
 * @internal
 */
final class TagResolver
{
    /**
     * The inputs as a flat list of [kind, value]: ['name', [display, normalized]],
     * ['key', int] or ['tag', Tag].
     *
     * @return list<array{0: 'name', 1: array{0: string, 1: string}}|array{0: 'key', 1: int}|array{0: 'tag', 1: Tag}>
     *
     * @throws InvalidArgumentException for any other value, or an empty or too long name
     */
    public static function parse(mixed $tags): array
    {
        $items = [];

        foreach (self::flatten($tags) as $value) {
            if (is_string($value)) {
                $items[] = ['name', TagNameRegistry::identity($value)];
            } elseif (is_int($value)) {
                if (ModelResolver::tagKeyType() !== 'integer') {
                    throw new InvalidArgumentException(MessageFormatter::format('integer_key', ['key' => $value]));
                }

                $items[] = ['key', $value];
            } elseif ($value instanceof Tag) {
                $items[] = ['tag', $value];
            } else {
                throw new InvalidArgumentException(MessageFormatter::format('invalid_tag', ['type' => get_debug_type($value)]));
            }
        }

        return $items;
    }

    /**
     * The tag a name resolves to in a type, or null.
     */
    public static function findByName(string $name, ?string $type = null): ?Tag
    {
        [, $normalized] = TagNameRegistry::identity($name);
        $keys = self::nameKeys([$normalized], TagTypes::column($type));

        if (! isset($keys[$normalized])) {
            return null;
        }

        $tag = ModelResolver::tag()->newQuery()->whereKey($keys[$normalized])->first();

        return $tag instanceof Tag ? $tag : null;
    }

    /**
     * Whether unknown names create tags: the model's autoCreatesTags(), or
     * pharaonic.tags.policy.auto_create without a model that has it.
     */
    public static function autoCreates(?Model $model = null): bool
    {
        if ($model !== null && method_exists($model, 'autoCreatesTags')) {
            return (bool) $model->autoCreatesTags();
        }

        return (bool) config('pharaonic.tags.policy.auto_create', true);
    }

    /**
     * The tags of names, the missing ones created under the global policy.
     *
     * @return Collection of Tag models
     */
    public static function findOrCreate(mixed $names, ?string $type): Collection
    {
        $items = self::parse($names);

        foreach ($items as $item) {
            if ($item[0] !== 'name') {
                throw new InvalidArgumentException(MessageFormatter::format('names_only'));
            }
        }

        $autoCreate = self::autoCreates();

        $tags = TransactionRunner::run(ModelResolver::tag()->getConnection(), static function () use ($items, $type, $autoCreate): array {
            return self::resolveForWrite($items, $type, $autoCreate);
        });

        return new Collection($tags);
    }

    /**
     * The tags to write, in the order given, without duplicates. Unknown names
     * are created (unless auto_create is off); keys and tags must exist and
     * be visible. With a type, keys and tags of another type are refused.
     *
     * Runs inside the write's transaction.
     *
     * @param  list<array{0: 'name', 1: array{0: string, 1: string}}|array{0: 'key', 1: int}|array{0: 'tag', 1: Tag}>  $items
     * @return list<Tag>
     *
     * @throws ModelNotFoundException when a key or tag is not found or not visible
     * @throws InvalidArgumentException when a key or tag has another type than the one given
     */
    public static function resolveForWrite(array $items, ?string $type, bool $autoCreate): array
    {
        $typeColumn = TagTypes::column($type);
        $names = [];
        $keys = [];

        foreach ($items as $item) {
            if ($item[0] === 'name') {
                // The first spelling of a name is the one a new tag gets.
                $names[$item[1][1]] ??= $item[1][0];
            } elseif ($item[0] === 'key') {
                $keys[] = $item[1];
            } else {
                $keys[] = self::modelKey($item[1]);
            }
        }

        $byName = self::nameKeys(array_map('strval', array_keys($names)), $typeColumn);
        $tags = self::load(array_merge(array_values($byName), $keys));

        // A name whose tag was deleted since its row was read is missing too.
        $byName = array_filter($byName, static function ($key) use ($tags): bool {
            return isset($tags[self::keyString($key)]);
        });

        $missing = array_diff_key($names, $byName);

        if ($missing !== [] && ! $autoCreate) {
            throw new TagPolicyException(MessageFormatter::format('policy_auto_create', ['names' => implode(', ', $missing)]));
        }

        foreach ($missing as $normalized => $display) {
            $tag = self::create($display, (string) $normalized, $typeColumn);
            $byName[$normalized] = $tag->getKey();
            $tags[self::keyString($tag->getKey())] = $tag;
        }

        $resolved = [];

        foreach ($items as $item) {
            if ($item[0] === 'name') {
                $key = $byName[$item[1][1]];
            } else {
                $key = $item[0] === 'key' ? $item[1] : self::modelKey($item[1]);

                if (! isset($tags[self::keyString($key)])) {
                    throw (new ModelNotFoundException)->setModel(ModelResolver::tagClass(), [$key]);
                }

                if ($type !== null && self::typeOf($tags[self::keyString($key)]) !== $typeColumn) {
                    throw new InvalidArgumentException(MessageFormatter::format('type_mismatch', [
                        'tag' => TypedResults::string($tags[self::keyString($key)], 'name'),
                        'type' => $type,
                    ]));
                }
            }

            $resolved[self::keyString($key)] = $tags[self::keyString($key)];
        }

        return array_values($resolved);
    }

    /**
     * For reads: the visible tag keys each input matches, one group per input,
     * in a type column value, or in every type with null. A name of every type
     * can match several tags; an unknown name, key or tag matches none.
     *
     * @param  list<array{0: 'name', 1: array{0: string, 1: string}}|array{0: 'key', 1: int}|array{0: 'tag', 1: Tag}>  $items
     * @return list<list<int|string>>
     */
    public static function resolveGroups(array $items, ?string $typeColumn): array
    {
        $normalized = [];
        $keys = [];

        foreach ($items as $item) {
            if ($item[0] === 'name') {
                $normalized[] = $item[1][1];
            } else {
                $keys[] = $item[0] === 'key' ? $item[1] : self::modelKey($item[1]);
            }
        }

        $byName = [];

        foreach (TagNameRegistry::lookup(array_values(array_unique($normalized)), $typeColumn) as $row) {
            $byName[TypedResults::string($row, 'normalized')][] = self::rowKey($row);
        }

        $found = [];

        if ($keys !== []) {
            $query = ModelResolver::tag()->newQuery()->whereKey($keys);

            if ($typeColumn !== null) {
                $query->where('type', $typeColumn);
            }

            $found = self::uniqueKeys($query->pluck(TypedResults::model($query)->getKeyName())->all());
        }

        $groups = [];

        foreach ($items as $item) {
            if ($item[0] === 'name') {
                $groups[] = array_values(self::uniqueKeys($byName[$item[1][1]] ?? []));
            } else {
                $key = self::keyString($item[0] === 'key' ? $item[1] : self::modelKey($item[1]));
                $groups[] = isset($found[$key]) ? [$found[$key]] : [];
            }
        }

        return $groups;
    }

    /**
     * The tag key every name of a type resolves to: [normalized => key].
     *
     * @param  list<string>  $normalized
     * @return array<string, int|string>
     */
    public static function nameKeys(array $normalized, string $typeColumn): array
    {
        $keys = [];

        foreach (TagNameRegistry::lookup($normalized, $typeColumn) as $row) {
            $keys[TypedResults::string($row, 'normalized')] = self::rowKey($row);
        }

        return $keys;
    }

    /**
     * Create a tag for a name nobody had when it was looked up. When a
     * concurrent write created it first, that tag is returned instead.
     */
    private static function create(string $display, string $normalized, string $typeColumn): Tag
    {
        $tag = ModelResolver::tag();
        $tag->setAttribute('type', TagTypes::fromColumn($typeColumn));
        TagNameRegistry::writeName($tag, $display);

        try {
            TransactionRunner::savepoint($tag->getConnection(), static function () use ($tag): void {
                $tag->save();
            });
        } catch (TagConflictException $exception) {
            // The name's row was inserted concurrently: it is read with a lock now.
            $rows = TagNameRegistry::lookup([$normalized], $typeColumn, true);
            $existing = $rows === [] ? null : ModelResolver::tag()->newQuery()->whereKey($rows[0]->getAttribute('tag_id'))->first();

            if ($existing instanceof Tag) {
                return $existing;
            }

            throw new RetryableWriteException(MessageFormatter::format('concurrent_change'), 0, $exception);
        } catch (Throwable $exception) {
            // Another tag took the slug since Sluggable looked: make it again on the next run.
            if (QueryErrorDetector::isUniqueViolation($exception)) {
                throw new RetryableWriteException(MessageFormatter::format('concurrent_change'), 0, $exception);
            }

            throw $exception;
        }

        return $tag;
    }

    /**
     * The visible tags with these keys: [key string => Tag].
     *
     * @param  list<int|string>  $keys
     * @return array<string, Tag>
     */
    private static function load(array $keys): array
    {
        if ($keys === []) {
            return [];
        }

        $tags = [];
        $query = ModelResolver::tag()->newQuery();
        $query->whereKey(array_values(array_unique($keys)));

        foreach (TypedResults::get($query, Tag::class) as $tag) {
            $tags[self::keyString($tag->getKey())] = $tag;
        }

        return $tags;
    }

    private static function modelKey(Tag $tag): int|string
    {
        $key = $tag->getKey();

        if (! $tag->exists || (! is_int($key) && ! is_string($key))) {
            throw (new ModelNotFoundException)->setModel(get_class($tag));
        }

        return $key;
    }

    private static function typeOf(Tag $tag): string
    {
        $type = $tag->getAttributes()['type'] ?? TagTypes::UNTYPED;

        return is_string($type) ? $type : TagTypes::UNTYPED;
    }

    /**
     * The tag key a tag_names row points to.
     */
    private static function rowKey(Model $row): int|string
    {
        $value = $row->getAttributes()['tag_id'] ?? null;

        return is_int($value) ? $value : (is_scalar($value) ? (string) $value : '');
    }

    public static function keyString(mixed $key): string
    {
        return is_int($key) || is_string($key) ? (string) $key : '';
    }

    /**
     * @param  array<mixed>  $keys
     * @return array<string, int|string>
     */
    private static function uniqueKeys(array $keys): array
    {
        $unique = [];

        foreach ($keys as $key) {
            if (is_int($key) || is_string($key)) {
                $unique[(string) $key] = $key;
            }
        }

        return $unique;
    }

    /**
     * @return list<mixed>
     */
    private static function flatten(mixed $tags): array
    {
        if (is_array($tags) || $tags instanceof Traversable) {
            $values = [];

            foreach ($tags as $value) {
                if (is_array($value) || ($value instanceof Traversable && ! $value instanceof Tag)) {
                    throw new InvalidArgumentException(MessageFormatter::format('invalid_tag', ['type' => get_debug_type($value)]));
                }

                $values[] = $value;
            }

            return $values;
        }

        return [$tags];
    }
}
