<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Support;

use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Locks the rows a write is about to change.
 *
 * @internal
 */
final class RowLocker
{
    /**
     * Lock the rows a query reads for the rest of the transaction. SQLite has
     * no row locks, so there the transaction takes the database's write lock
     * before it reads: a SQLite transaction that reads before it writes fails
     * ("database is locked") instead of waiting for another writer.
     */
    public static function lock(QueryBuilder $query): void
    {
        $query->lockForUpdate();
        $connection = $query->getConnection();

        // Any write takes SQLite's lock on the whole database; this one changes nothing.
        if (ConnectionInspector::driver($connection) === 'sqlite' && $connection->transactionLevel() > 0) {
            $connection->table(ModelResolver::taggable()->getTable())->where('id', '<', 0)->delete();
        }
    }
}
