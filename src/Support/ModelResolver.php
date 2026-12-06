<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Support;

use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Config;
use Pharaonic\Laravel\Tags\Contracts\TagNormalizer;
use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Models\Taggable;
use Pharaonic\Laravel\Tags\Models\TagName;
use UnexpectedValueException;

/**
 * The configured models, key types and normalizer, read on every call so a
 * changed configuration applies at once.
 *
 * @internal
 */
final class ModelResolver
{
    public const KEY_TYPES = ['integer', 'uuid', 'ulid', 'string'];

    public const TAG_KEY_TYPES = ['integer', 'uuid', 'ulid'];

    /**
     * @return class-string<Tag>
     */
    public static function tagClass(): string
    {
        /** @var class-string<Tag> */
        return self::modelClass('tag', Tag::class);
    }

    /**
     * @return class-string<TagName>
     */
    public static function tagNameClass(): string
    {
        /** @var class-string<TagName> */
        return self::modelClass('tag_name', TagName::class);
    }

    /**
     * @return class-string<Taggable>
     */
    public static function taggableClass(): string
    {
        /** @var class-string<Taggable> */
        return self::modelClass('taggable', Taggable::class);
    }

    public static function tag(): Tag
    {
        $class = self::tagClass();

        return new $class;
    }

    /**
     * A query on the tag model without its global scopes.
     *
     * @return Builder<Tag>
     */
    public static function tagQuery(): Builder
    {
        return self::tag()->newQuery()->withoutGlobalScopes();
    }

    public static function tagName(): TagName
    {
        $class = self::tagNameClass();

        return new $class;
    }

    public static function taggable(): Taggable
    {
        $class = self::taggableClass();

        return new $class;
    }

    /**
     * The configured table name, or the default.
     */
    public static function table(string $key, string $default): string
    {
        $table = Config::get('pharaonic.tags.tables.'.$key);

        return is_string($table) && $table !== '' ? $table : $default;
    }

    /**
     * The configured connection name, or null for the default connection.
     */
    public static function connection(): ?string
    {
        $connection = Config::get('pharaonic.tags.connection');

        return is_string($connection) && $connection !== '' ? $connection : null;
    }

    /**
     * How the taggables table stores the keys of tagged models.
     */
    public static function keyType(): string
    {
        return self::choice('key_type', self::KEY_TYPES);
    }

    /**
     * The primary key type of the tags table.
     */
    public static function tagKeyType(): string
    {
        return self::choice('tag_key_type', self::TAG_KEY_TYPES);
    }

    public static function normalizer(): TagNormalizer
    {
        $class = Config::get('pharaonic.tags.normalizer', TagNameNormalizer::class);

        if (! is_string($class) || ! is_a($class, TagNormalizer::class, true)) {
            throw new UnexpectedValueException(MessageFormatter::format('invalid_setting', [
                'setting' => 'pharaonic.tags.normalizer',
                'expected' => TagNormalizer::class,
            ]));
        }

        return TypedResults::instance(Container::getInstance()->make($class), TagNormalizer::class);
    }

    /**
     * @param  list<string>  $choices
     */
    private static function choice(string $key, array $choices): string
    {
        $value = Config::get('pharaonic.tags.'.$key, 'integer');

        if (! is_string($value) || ! in_array($value, $choices, true)) {
            throw new UnexpectedValueException(MessageFormatter::format('invalid_setting', [
                'setting' => 'pharaonic.tags.'.$key,
                'expected' => implode(', ', $choices),
            ]));
        }

        return $value;
    }

    /**
     * @param  class-string  $base
     * @return class-string
     */
    private static function modelClass(string $key, string $base): string
    {
        $class = Config::get('pharaonic.tags.models.'.$key);

        if ($class === null || $class === '') {
            return $base;
        }

        if (! is_string($class) || ! is_a($class, $base, true)) {
            throw new UnexpectedValueException(MessageFormatter::format('invalid_setting', [
                'setting' => 'pharaonic.tags.models.'.$key,
                'expected' => $base,
            ]));
        }

        return $class;
    }
}
