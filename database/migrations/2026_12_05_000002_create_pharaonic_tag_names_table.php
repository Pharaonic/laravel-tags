<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Pharaonic\Laravel\Tags\Support\ModelResolver;
use Pharaonic\Laravel\Tags\Support\TagTables;

/**
 * Every name a tag answers to: its name, translations and aliases. The
 * unique (type, normalized) index keeps each name to one tag.
 */
class CreatePharaonicTagNamesTable extends Migration
{
    public function up(): void
    {
        $name = ModelResolver::tagName()->getTable();

        TagTables::ensureMissing($name);

        TagTables::schema()->create($name, function (Blueprint $table) use ($name) {
            $table->bigIncrements('id');
            TagTables::key($table, 'tag_id', ModelResolver::tagKeyType());
            TagTables::exact($table->string('type', 64)->default(''));
            $table->string('name', 255);
            TagTables::exact($table->string('normalized', 255));
            $table->string('locale', 16)->default('');
            $table->boolean('is_alias')->default(false);
            $table->timestamps();

            $table->unique(['type', 'normalized'], $name.'_identity_unique');
            $table->index(['tag_id', 'is_alias'], $name.'_tag_index');

            $table->foreign('tag_id', $name.'_tag_foreign')
                ->references('id')->on(ModelResolver::tag()->getTable())
                ->onDelete('cascade');
        });
    }

    public function down(): void
    {
        TagTables::schema()->dropIfExists(ModelResolver::tagName()->getTable());
    }
}
