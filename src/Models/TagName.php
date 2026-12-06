<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Pharaonic\Laravel\Tags\Support\ModelResolver;

/**
 * One name a tag answers to: its own name, a translation of it, or an alias.
 *
 * The unique (type, normalized) index on this table is what keeps a
 * name to one tag, for names and aliases alike, even under concurrent writes.
 * The package writes these rows; change them through the Tag methods.
 *
 * @property int $id
 * @property int|string $tag_id
 * @property string $type
 * @property string $name
 * @property string $normalized
 * @property string $locale
 * @property bool $is_alias
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class TagName extends Model
{
    /**
     * @var array<string, string>
     */
    protected $casts = [
        'is_alias' => 'boolean',
    ];

    /**
     * @var array<int, string>
     */
    protected $guarded = ['*'];

    /**
     * The table from pharaonic.tags.tables.tag_names, unless a subclass sets $table.
     *
     * @return string
     */
    public function getTable()
    {
        return $this->table ?: ModelResolver::table('tag_names', 'tag_names');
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
     * The tag this name belongs to.
     *
     * @return BelongsTo<Tag, $this>
     */
    public function tag(): BelongsTo
    {
        return $this->belongsTo(ModelResolver::tagClass(), 'tag_id');
    }

    /**
     * The locale of the name, or null for a name of every locale.
     *
     * @param  string|null  $value
     */
    public function getLocaleAttribute(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }
}
