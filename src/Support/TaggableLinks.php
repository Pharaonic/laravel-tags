<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Support;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Pharaonic\Laravel\Tags\Exceptions\RetryableWriteException;
use Stringable;
use Throwable;

/**
 * The taggables rows of tagged models: how a model is stored there, the row
 * lock that serializes the tagging writes of one model, and reading its links.
 *
 * @internal
 */
final class TaggableLinks
{
    public const TYPE_LENGTH = 191;

    public const KEY_LENGTH = 64;

    public const CHUNK = 500;

    /**
     * The morph type and key the taggables table stores for a saved model.
     *
     * @return array{0: string, 1: int|string}
     *
     * @throws InvalidArgumentException for an unsaved model, or a type or key that does not fit
     */
    public static function morph(Model $model): array
    {
        $key = $model->getKey();

        if (! $model->exists || ! (is_int($key) || is_string($key) || $key instanceof Stringable) || (string) $key === '') {
            throw new InvalidArgumentException(MessageFormatter::format('unsaved_taggable', ['model' => get_class($model)]));
        }

        $type = $model->getMorphClass();

        if (mb_strlen($type) > self::TYPE_LENGTH) {
            throw new InvalidArgumentException(MessageFormatter::format('type_too_long', [
                'model' => get_class($model),
                'max' => self::TYPE_LENGTH,
            ]));
        }

        $keyType = ModelResolver::keyType();
        $string = (string) $key;

        if ($keyType === 'integer') {
            if (! is_int($key) && preg_match('/^[0-9]+$/', $string) !== 1) {
                throw new InvalidArgumentException(MessageFormatter::format('key_mismatch', [
                    'model' => get_class($model),
                    'type' => $keyType,
                ]));
            }

            return [$type, (int) $string];
        }

        $patterns = [
            'uuid' => '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i',
            'ulid' => '/^[0-9A-HJKMNP-TV-Z]{26}$/i',
        ];

        if (isset($patterns[$keyType]) && preg_match($patterns[$keyType], $string) !== 1) {
            throw new InvalidArgumentException(MessageFormatter::format('key_mismatch', [
                'model' => get_class($model),
                'type' => $keyType,
            ]));
        }

        if (mb_strlen($string) > self::KEY_LENGTH) {
            throw new InvalidArgumentException(MessageFormatter::format('key_too_long', [
                'model' => get_class($model),
                'max' => self::KEY_LENGTH,
            ]));
        }

        return [$type, $string];
    }

    /**
     * The saved models, without duplicates, grouped by class: [class => [key => model]].
     *
     * @param  list<Model>  $models
     * @return array<class-string<Model>, array<string, Model>>
     */
    public static function group(array $models): array
    {
        $groups = [];

        foreach ($models as $model) {
            [, $key] = self::morph($model);
            $groups[get_class($model)][(string) $key] = $model;
        }

        return $groups;
    }

    /**
     * Serialize the tagging writes of these models for the rest of the
     * transaction.
     *
     * On MySQL, MariaDB and PostgreSQL the models' own rows are locked for
     * update, in key order, when they live on the tags connection. On SQLite,
     * whose writes are serialized by the database file, the transaction takes
     * the write lock at once: a SQLite transaction that reads before it writes
     * fails ("database is locked") instead of waiting for another writer.
     *
     * @param  array<string, Model>  $models  of one class
     */
    public static function lock(ConnectionInterface $connection, array $models): void
    {
        if ($models === []) {
            return;
        }

        if (ConnectionInspector::driver($connection) === 'sqlite') {
            $connection->table(ModelResolver::taggable()->getTable())->where('id', '<', 0)->delete();

            return;
        }

        $first = current($models);

        if (ConnectionInspector::name($first->getConnection()) !== ConnectionInspector::name($connection)) {
            return;
        }

        $keys = [];

        foreach ($models as $model) {
            $keys[] = $model->getKey();
        }

        sort($keys);

        $connection->table($first->getTable())
            ->whereIn($first->getKeyName(), $keys)
            ->orderBy($first->getKeyName())
            ->lockForUpdate()
            ->pluck($first->getKeyName());
    }

    /**
     * The links of the models, with the type of each tag:
     * [model key => [tag key => link]]. With a type column value, only links
     * to tags of that type.
     *
     * @param  array<string, Model>  $models  of one class
     * @return array<string, array<string, array{id: int, tag_id: int|string, type: string, position: int, metadata: string|null}>>
     */
    public static function current(array $models, ?string $typeColumn = null): array
    {
        if ($models === []) {
            return [];
        }

        $first = reset($models);
        [$morphType] = self::morph($first);
        $keys = [];

        foreach ($models as $model) {
            [, $keys[]] = self::morph($model);
        }

        $taggable = ModelResolver::taggable();
        $tag = ModelResolver::tag();
        $links = $taggable->getTable();
        $tags = $tag->getTable();

        $query = $taggable->newQuery()->toBase()
            ->join($tags, $tags.'.'.$tag->getKeyName(), '=', $links.'.tag_id')
            ->where($links.'.taggable_type', $morphType)
            ->whereIn($links.'.taggable_id', $keys)
            ->select([
                $links.'.id', $links.'.tag_id', $links.'.taggable_id', $links.'.position',
                $links.'.metadata', $tags.'.type',
            ]);

        if ($typeColumn !== null) {
            $query->where($tags.'.type', $typeColumn);
        }

        $current = [];

        foreach ($query->get() as $row) {
            $row = (array) $row;
            $tagKey = $row['tag_id'];
            $metadata = $row['metadata'];

            $current[self::string($row['taggable_id'])][self::string($tagKey)] = [
                'id' => (int) self::string($row['id']),
                'tag_id' => is_int($tagKey) ? $tagKey : self::string($tagKey),
                'type' => self::string($row['type']),
                'position' => (int) self::string($row['position']),
                'metadata' => is_string($metadata) ? $metadata : null,
            ];
        }

        return $current;
    }

    /**
     * Insert taggings in one statement. A tag deleted since it was resolved
     * (a foreign key refuses the row), or a tagging another connection added
     * meanwhile (the unique index refuses it), makes the write run again.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public static function insert(array $rows): void
    {
        $taggable = ModelResolver::taggable();

        try {
            TransactionRunner::savepoint($taggable->getConnection(), static function () use ($taggable, $rows): void {
                foreach (array_chunk($rows, self::CHUNK) as $chunk) {
                    $taggable->newQuery()->toBase()->insert($chunk);
                }
            });
        } catch (Throwable $exception) {
            if (QueryErrorDetector::isForeignKeyViolation($exception) || QueryErrorDetector::isUniqueViolation($exception)) {
                throw new RetryableWriteException(MessageFormatter::format('concurrent_change'), 0, $exception);
            }

            throw $exception;
        }
    }

    /**
     * Metadata as the JSON the taggables table stores: keys sorted at every
     * depth, so equal metadata is stored, and compared, the same way.
     *
     * @param  array<array-key, mixed>|null  $metadata
     */
    public static function encode(?array $metadata): ?string
    {
        if ($metadata === null) {
            return null;
        }

        $json = json_encode(self::sortKeys($metadata), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);

        if ($json === false) {
            throw new InvalidArgumentException(MessageFormatter::format('invalid_metadata'));
        }

        return $json;
    }

    /**
     * Whether stored metadata equals the given metadata.
     *
     * @param  array<array-key, mixed>  $metadata
     */
    public static function holds(?string $stored, array $metadata): bool
    {
        if ($stored === null) {
            return false;
        }

        $decoded = json_decode($stored, true);

        return is_array($decoded) && self::encode($decoded) === self::encode($metadata);
    }

    /**
     * @param  array<array-key, mixed>  $value
     * @return array<array-key, mixed>
     */
    private static function sortKeys(array $value): array
    {
        // array_is_list() needs PHP 8.1.
        if ($value !== [] && array_keys($value) !== range(0, count($value) - 1)) {
            ksort($value);
        }

        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = self::sortKeys($item);
            }
        }

        return $value;
    }

    private static function string(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
