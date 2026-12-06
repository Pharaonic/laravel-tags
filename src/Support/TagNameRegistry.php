<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Support;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Config;
use InvalidArgumentException;
use Pharaonic\Laravel\Tags\Events\TagAliasAdded;
use Pharaonic\Laravel\Tags\Events\TagAliasRemoved;
use Pharaonic\Laravel\Tags\Exceptions\RetryableWriteException;
use Pharaonic\Laravel\Tags\Exceptions\TagConflictException;
use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Models\TagName;
use Throwable;

/**
 * Reads and writes the tag_names rows: the names a tag answers to.
 *
 * A tag's own names (its name, and with Laravel Translatable every
 * translation of it) are kept in step with the tag on every save; aliases are
 * added and removed explicitly. Every name of a type belongs to one tag: the
 * unique (type, normalized) index decides, so a name cannot
 * become both one tag's name and another tag's alias, even concurrently.
 *
 * @internal
 */
final class TagNameRegistry
{
    public const NAME_LENGTH = 255;

    public const LOCALE_LENGTH = 16;

    /**
     * Whether the tag model translates its name with Laravel Translatable.
     */
    public static function translatesNames(Tag $tag): bool
    {
        return self::call($tag, 'isTranslatableField', ['name']) === true;
    }

    /**
     * The translated name in the current locale, or the first translation.
     */
    public static function firstTranslatedName(Tag $tag): ?string
    {
        $current = self::call($tag, 'getTranslation', ['name', self::locale()]);

        if (is_string($current) && $current !== '') {
            return $current;
        }

        foreach (self::translations($tag) as $value) {
            return $value;
        }

        return null;
    }

    /**
     * Set the tag's name, and with a translated name its translation in the
     * current locale.
     *
     * @throws InvalidArgumentException for an empty or too long name
     */
    public static function writeName(Tag $tag, string $name): void
    {
        [$display] = self::identity($name);

        $tag->setRawAttributes(array_merge($tag->getAttributes(), ['name' => $display]));

        if (self::translatesNames($tag)) {
            self::call($tag, 'setTranslation', ['name', self::locale(), $display]);
        }
    }

    /**
     * The display form and identity of a name.
     *
     * @return array{0: string, 1: string}
     *
     * @throws InvalidArgumentException for an empty or too long name
     */
    public static function identity(string $name): array
    {
        $normalizer = ModelResolver::normalizer();
        $display = $normalizer->display($name);
        $normalized = $normalizer->normalize($display);

        if ($display === '' || $normalized === '') {
            throw new InvalidArgumentException(MessageFormatter::format('invalid_name'));
        }

        if (mb_strlen($display) > self::NAME_LENGTH || mb_strlen($normalized) > self::NAME_LENGTH) {
            throw new InvalidArgumentException(MessageFormatter::format('name_too_long', ['max' => self::NAME_LENGTH]));
        }

        return [$display, $normalized];
    }

    /**
     * Bring the tag's own names in step with its name and translations, inside
     * the save's transaction. An alias of the tag that became one of its names
     * turns into a name.
     *
     * @throws TagConflictException when another tag of the type has one of the names
     */
    public static function sync(Tag $tag): void
    {
        $wanted = self::ownNames($tag);
        $existing = [];

        foreach (self::rows()->where('tag_id', $tag->getKey())->get() as $row) {
            $existing[self::string($row, 'normalized')] = $row;
        }

        $now = $tag->freshTimestampString();
        $connection = $tag->getConnection();

        foreach ($existing as $normalized => $row) {
            if (! isset($wanted[$normalized]) && ! (bool) self::value($row, 'is_alias')) {
                self::rows()->where('id', self::value($row, 'id'))->delete();
            }
        }

        foreach ($wanted as $normalized => [$name, $locale]) {
            $row = $existing[$normalized] ?? null;

            if ($row !== null) {
                if ((bool) self::value($row, 'is_alias') || self::string($row, 'name') !== $name || self::string($row, 'locale') !== $locale) {
                    self::rows()->where('id', self::value($row, 'id'))->update([
                        'name' => $name,
                        'locale' => $locale,
                        'is_alias' => false,
                        'updated_at' => $now,
                    ]);
                }

                continue;
            }

            self::insert($tag, [
                'tag_id' => $tag->getKey(),
                'type' => TagTypes::of($tag),
                'name' => $name,
                'normalized' => $normalized,
                'locale' => $locale,
                'is_alias' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ], $connection);
        }
    }

    /**
     * Add an alias to the tag; the alias it already has when it has one.
     *
     * @throws TagConflictException when another tag of the type has the name
     */
    public static function addAlias(Tag $tag, string $alias, ?string $locale): TagName
    {
        [$display, $normalized] = self::identity($alias);
        $locale = self::validLocale($locale);

        /** @var array{0: TagName, 1: bool} $result */
        $result = TransactionRunner::run($tag->getConnection(), function () use ($tag, $display, $normalized, $locale): array {
            self::lockTag($tag);

            $own = self::model()->newQuery()
                ->where('tag_id', $tag->getKey())
                ->where('normalized', $normalized)
                ->first();

            if ($own instanceof TagName) {
                return [$own, false];
            }

            $now = $tag->freshTimestampString();

            self::insert($tag, [
                'tag_id' => $tag->getKey(),
                'type' => TagTypes::of($tag),
                'name' => $display,
                'normalized' => $normalized,
                'locale' => $locale,
                'is_alias' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ], $tag->getConnection());

            $query = self::model()->newQuery();
            $query->where('tag_id', $tag->getKey());
            $query->where('normalized', $normalized);
            $created = TypedResults::instance($query->firstOrFail(), TagName::class);

            return [$created, true];
        });

        [$name, $created] = $result;

        if ($created) {
            EventSwitch::dispatch($tag->getConnection(), new TagAliasAdded($tag, $name));
        }

        return $name;
    }

    /**
     * Remove an alias from the tag. True when the tag had it.
     */
    public static function removeAlias(Tag $tag, string $alias): bool
    {
        try {
            [, $normalized] = self::identity($alias);
        } catch (InvalidArgumentException $exception) {
            return false;
        }

        /** @var TagName|null $removed */
        $removed = TransactionRunner::run($tag->getConnection(), function () use ($tag, $normalized): ?TagName {
            $query = self::model()->newQuery();
            $query->where('tag_id', $tag->getKey());
            $query->where('normalized', $normalized);
            $query->where('is_alias', true);
            RowLocker::lock($query->getQuery());
            $row = $query->first();

            if (! $row instanceof TagName) {
                return null;
            }

            return self::rows()->where('id', $row->getKey())->delete() > 0 ? $row : null;
        });

        if ($removed === null) {
            return false;
        }

        EventSwitch::dispatch($tag->getConnection(), new TagAliasRemoved($tag, $removed));

        return true;
    }

    /**
     * The tag_names rows of the identities in a type.
     *
     * @param  list<string>  $normalized
     * @return list<TagName>
     */
    public static function lookup(array $normalized, ?string $type, bool $lock = false): array
    {
        if ($normalized === []) {
            return [];
        }

        $query = self::model()->newQuery();
        $base = $query->getQuery();
        $base->whereIn('normalized', $normalized);

        if ($type !== null) {
            $base->where('type', $type);
        }

        if ($lock) {
            $base->useWritePdo();

            if ($base->getConnection()->transactionLevel() > 0) {
                RowLocker::lock($base);
            }
        }

        return TypedResults::get($query, TagName::class);
    }

    /**
     * The tag's own names: [normalized => [display, locale]]. Its name has no
     * locale; each translation that is a different name carries its locale.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    private static function ownNames(Tag $tag): array
    {
        $names = [];
        $name = $tag->getAttributes()['name'] ?? null;

        if (is_string($name) && $name !== '') {
            [$display, $normalized] = self::identity($name);
            $names[$normalized] = [$display, ''];
        }

        foreach (self::translations($tag) as $locale => $value) {
            [$display, $normalized] = self::identity($value);

            // The name keeps its own spelling; a translation equal to it gives it its locale.
            if (! isset($names[$normalized])) {
                $names[$normalized] = [$display, self::validLocale($locale)];
            } elseif ($names[$normalized][1] === '') {
                $names[$normalized][1] = self::validLocale($locale);
            }
        }

        return $names;
    }

    /**
     * The non-empty translations of a translated name: [locale => name].
     *
     * @return array<string, string>
     */
    private static function translations(Tag $tag): array
    {
        if (! self::translatesNames($tag)) {
            return [];
        }

        $values = self::call($tag, 'getTranslations', ['name']);
        $translations = [];

        foreach (is_array($values) ? $values : [] as $locale => $value) {
            if (is_string($value) && trim($value) !== '') {
                $translations[(string) $locale] = $value;
            }
        }

        ksort($translations);

        return $translations;
    }

    /**
     * Insert a row in a savepoint. When the unique index refuses it, the row
     * that holds the name is read with a lock: another tag's name is a
     * conflict; a row that vanished in the meantime makes the write run again.
     *
     * @param  array{tag_id: mixed, type: string, name: string, normalized: string, locale: string, is_alias: bool, created_at: string, updated_at: string}  $row
     */
    private static function insert(Tag $tag, array $row, ConnectionInterface $connection): void
    {
        try {
            TransactionRunner::savepoint($connection, static function () use ($row): void {
                self::rows()->insert($row);
            });
        } catch (Throwable $exception) {
            if (! QueryErrorDetector::isUniqueViolation($exception)) {
                throw $exception;
            }

            $holders = self::lookup([$row['normalized']], $row['type'], true);
            $holder = $holders[0] ?? null;

            if ($holder === null) {
                throw new RetryableWriteException(MessageFormatter::format('concurrent_change'), 0, $exception);
            }

            $owner = ModelResolver::tagQuery()->whereKey($holder->getAttribute('tag_id'))->first();

            throw new TagConflictException(MessageFormatter::format('name_taken', [
                'name' => $row['name'],
                'tag' => $owner instanceof Tag ? TypedResults::string($owner, 'name') : TypedResults::string($holder, 'tag_id'),
            ]), 0, $exception);
        }
    }

    /**
     * Lock the tag's row for the rest of the transaction, so a concurrent merge
     * or delete waits; a tag that is gone is not found.
     */
    public static function lockTag(Tag $tag): void
    {
        $query = $tag->newQuery()->withoutGlobalScopes()->whereKey($tag->getKey());
        $query->getQuery()->useWritePdo();
        RowLocker::lock($query->getQuery());

        if (! $tag->exists || $query->first() === null) {
            throw (new ModelNotFoundException)->setModel(get_class($tag), [TagResolver::keyString($tag->getKey())]);
        }
    }

    private static function model(): TagName
    {
        return ModelResolver::tagName();
    }

    private static function rows(): QueryBuilder
    {
        return self::model()->newQuery()->toBase();
    }

    private static function validLocale(?string $locale): string
    {
        if ($locale === null || $locale === '') {
            return '';
        }

        if (mb_strlen($locale) > self::LOCALE_LENGTH || preg_match('/^[A-Za-z0-9_-]+$/', $locale) !== 1) {
            throw new InvalidArgumentException(MessageFormatter::format('invalid_locale', ['locale' => $locale]));
        }

        return $locale;
    }

    private static function locale(): string
    {
        $locale = Config::get('app.locale');

        return is_string($locale) && $locale !== '' ? $locale : 'en';
    }

    /**
     * @param  mixed  $row  a query row
     */
    private static function value(mixed $row, string $key): mixed
    {
        if (is_array($row)) {
            return $row[$key] ?? null;
        }

        return is_object($row) ? ($row->{$key} ?? null) : null;
    }

    /**
     * @param  mixed  $row  a query row
     */
    private static function string(mixed $row, string $key): string
    {
        $value = self::value($row, $key);

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * Call a Laravel Translatable method when the model has it, null otherwise.
     * The package never requires Translatable, so its methods are called by name.
     *
     * @param  array<int, mixed>  $arguments
     * @return mixed
     */
    private static function call(object $target, string $method, array $arguments = [])
    {
        $callback = [$target, $method];

        return method_exists($target, $method) && is_callable($callback) ? $callback(...$arguments) : null;
    }
}
