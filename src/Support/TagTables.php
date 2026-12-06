<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;
use Illuminate\Database\Schema\ColumnDefinition;
use RuntimeException;

/**
 * Shared pieces of the package migrations.
 *
 * @internal
 */
final class TagTables
{
    /**
     * The schema builder of the tags connection.
     */
    public static function schema(): Builder
    {
        return ModelResolver::tag()->getConnection()->getSchemaBuilder();
    }

    /**
     * Refuse to create a table that already exists: pharaonic/laravel-taggable
     * and spatie/laravel-tags use the same names.
     */
    public static function ensureMissing(string $table): void
    {
        if (self::schema()->hasTable($table)) {
            throw new RuntimeException(MessageFormatter::format('table_exists', ['table' => $table]));
        }
    }

    /**
     * Add a key column of the given type: integer, uuid, ulid or string.
     */
    public static function key(Blueprint $table, string $column, string $type): ColumnDefinition
    {
        return match ($type) {
            'integer' => $table->unsignedBigInteger($column),
            'uuid' => $table->uuid($column),
            'ulid' => $table->char($column, 26),
            default => self::exact($table->string($column, 64)),
        };
    }

    /**
     * Compare the column byte for byte.
     *
     * MySQL and MariaDB collations ignore case and accents, which would make
     * "café" and "cafe", or "PHP" and "php", the same value. The
     * other drivers already compare exactly.
     */
    public static function exact(ColumnDefinition $column): ColumnDefinition
    {
        $connection = ModelResolver::tag()->getConnection();

        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            return $column;
        }

        $charset = $connection->getConfig('charset');

        return $column->collation((is_string($charset) && $charset !== '' ? $charset : 'utf8mb4').'_bin');
    }
}
