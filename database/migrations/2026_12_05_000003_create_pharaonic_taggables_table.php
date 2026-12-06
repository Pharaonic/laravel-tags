<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Pharaonic\Laravel\Tags\Support\ModelResolver;
use Pharaonic\Laravel\Tags\Support\TagTables;

/**
 * One row per tagged model. The unique index keeps a tag on a model once.
 */
class CreatePharaonicTaggablesTable extends Migration
{
    public function up(): void
    {
        $name = ModelResolver::taggable()->getTable();

        TagTables::ensureMissing($name);

        TagTables::schema()->create($name, function (Blueprint $table) use ($name) {
            $table->bigIncrements('id');
            TagTables::key($table, 'tag_id', ModelResolver::tagKeyType());
            TagTables::exact($table->string('taggable_type', 191));
            TagTables::key($table, 'taggable_id', ModelResolver::keyType());
            $table->unsignedInteger('position')->default(0);
            $table->json('metadata')->nullable();
            $table->timestamps();

            // Also serves "the tags of a model": its first two columns.
            $table->unique(['taggable_type', 'taggable_id', 'tag_id'], $name.'_unique_link');
            $table->index(['tag_id', 'taggable_type'], $name.'_tag_index');

            $table->foreign('tag_id', $name.'_tag_foreign')
                ->references('id')->on(ModelResolver::tag()->getTable())
                ->onDelete('cascade');
        });
    }

    public function down(): void
    {
        TagTables::schema()->dropIfExists(ModelResolver::taggable()->getTable());
    }
}
