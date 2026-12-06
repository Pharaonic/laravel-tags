<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Tests\Concerns;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * The package tables on a second connection, named "other".
 */
trait UsesOtherConnection
{
    protected function configure($config): void
    {
        $config->set('database.connections.other', self::connection());
        $config->set('pharaonic.tags.connection', 'other');
    }

    protected function freshDatabase(): void
    {
        parent::freshDatabase();

        $schema = DB::connection('other')->getSchemaBuilder();

        // On MySQL, MariaDB and PostgreSQL both connections open the same database.
        if (! $schema->hasTable('posts')) {
            $schema->create('posts', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('title')->nullable();
                $table->timestamps();
            });
        }
    }
}
