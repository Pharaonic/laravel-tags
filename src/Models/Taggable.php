<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphPivot;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Pharaonic\Laravel\Tags\Support\ModelResolver;

/**
 * One tag on one tagged model, with its position among the model's tags and
 * its metadata. The unique (taggable_type, taggable_id, tag_id) index keeps a
 * tag on a model once.
 *
 * @property int $id
 * @property int|string $tag_id
 * @property string $taggable_type
 * @property int|string $taggable_id
 * @property int $position
 * @property array<array-key, mixed>|null $metadata
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Taggable extends MorphPivot
{
    /**
     * @var bool
     */
    public $incrementing = true;

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'position' => 'integer',
        'metadata' => 'array',
    ];

    /**
     * The table from pharaonic.tags.tables.taggables, unless a subclass sets $table.
     *
     * @return string
     */
    public function getTable()
    {
        return $this->table ?: ModelResolver::table('taggables', 'taggables');
    }

    /**
     * The connection from pharaonic.tags.connection, unless a subclass sets $connection.
     *
     * @return string|null
     */
    public function getConnectionName()
    {
        // Laravel 13 also allows an enum here; a string set on the model wins.
        return is_string($this->connection) ? $this->connection : ModelResolver::connection();
    }

    /**
     * The tag.
     *
     * @return BelongsTo<Tag, $this>
     */
    public function tag(): BelongsTo
    {
        return $this->belongsTo(ModelResolver::tagClass(), 'tag_id');
    }

    /**
     * The tagged model.
     *
     * @return MorphTo<Model, $this>
     */
    public function taggable(): MorphTo
    {
        return $this->morphTo('taggable', 'taggable_type', 'taggable_id');
    }
}
