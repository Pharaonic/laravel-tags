<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Pharaonic\Laravel\Tags\Support\ModelResolver;
use Pharaonic\Laravel\Tags\Support\TagTables;

/**
 * The tags themselves. Untyped tags store an empty type, never NULL.
 */
class CreatePharaonicTagsTable extends Migration
{
    public function up(): void
    {
        $name = ModelResolver::tag()->getTable();

        TagTables::ensureMissing($name);

        TagTables::schema()->create($name, function (Blueprint $table) use ($name) {
            if (ModelResolver::tagKeyType() === 'integer') {
                $table->bigIncrements('id');
            } else {
                TagTables::key($table, 'id', ModelResolver::tagKeyType())->primary();
            }

            TagTables::exact($table->string('type', 64)->default(''));
            $table->string('name', 255);
            TagTables::exact($table->string('slug', 255)->nullable());
            $table->unsignedInteger('position')->default(0);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique('slug', $name.'_slug_unique');
            $table->index(['type', 'position'], $name.'_type_position_index');
        });
    }

    public function down(): void
    {
        TagTables::schema()->dropIfExists(ModelResolver::tag()->getTable());
    }
}
