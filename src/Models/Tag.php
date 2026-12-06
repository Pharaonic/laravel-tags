<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;
use LogicException;
use Pharaonic\Laravel\Sluggable\Sluggable;
use Pharaonic\Laravel\Tags\Actions\AttachTagsAction;
use Pharaonic\Laravel\Tags\Actions\DetachTagsAction;
use Pharaonic\Laravel\Tags\Actions\MergeTagsAction;
use Pharaonic\Laravel\Tags\Actions\SyncTagsAction;
use Pharaonic\Laravel\Tags\Events\TagCreated;
use Pharaonic\Laravel\Tags\Events\TagDeleted;
use Pharaonic\Laravel\Tags\Events\TagRenamed;
use Pharaonic\Laravel\Tags\Relations\TagsMorphToMany;
use Pharaonic\Laravel\Tags\Support\EventSwitch;
use Pharaonic\Laravel\Tags\Support\KeyGenerator;
use Pharaonic\Laravel\Tags\Support\MessageFormatter;
use Pharaonic\Laravel\Tags\Support\ModelResolver;
use Pharaonic\Laravel\Tags\Support\RowLocker;
use Pharaonic\Laravel\Tags\Support\TagDiscovery;
use Pharaonic\Laravel\Tags\Support\TagNameRegistry;
use Pharaonic\Laravel\Tags\Support\TagResolver;
use Pharaonic\Laravel\Tags\Support\TagTypes;
use Pharaonic\Laravel\Tags\Support\TransactionRunner;

/**
 * A tag: a display name, an optional type, a slug made by Laravel Sluggable,
 * a global position and metadata.
 *
 * The names it answers to (its name, the translations of its name and its
 * aliases) live in the tag_names table, whose unique index keeps a name to one
 * tag of a type.
 *
 * @property int|string $id
 * @property string|null $type
 * @property string $name
 * @property string|null $slug
 * @property int $position
 * @property array<array-key, mixed>|null $metadata
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Tag extends Model
{
    use Sluggable;

    /**
     * Passed as a type to read, detach, sync or clear tags of every type.
     */
    public const ANY_TYPE = '*';

    /**
     * @var array<int, string>
     */
    protected $fillable = ['name', 'type', 'position', 'metadata'];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'position' => 'integer',
        'metadata' => 'array',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'type' => '',
        'position' => 0,
    ];

    /**
     * @return void
     */
    protected static function boot()
    {
        parent::boot();

        // The names, the checks and the package events are kept in save() and
        // delete(), not in model event listeners: Event::fake() and
        // withoutEvents() silence model events, never the tag's integrity.
    }

    /**
     * The table from pharaonic.tags.tables.tags, unless a subclass sets $table.
     *
     * @return string
     */
    public function getTable()
    {
        return $this->table ?: ModelResolver::table('tags', 'tags');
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
     * @return bool
     */
    public function getIncrementing()
    {
        return ModelResolver::tagKeyType() === 'integer' && $this->incrementing;
    }

    /**
     * @return string
     */
    public function getKeyType()
    {
        return ModelResolver::tagKeyType() === 'integer' ? $this->keyType : 'string';
    }

    /**
     * Save the tag and its names in one transaction.
     *
     * @param  array<string, mixed>  $options
     * @return bool
     */
    public function save(array $options = [])
    {
        return $this->restoringOnFailure(function () use ($options): bool {
            return (bool) TransactionRunner::once($this->getConnection(), function () use ($options): bool {
                return $this->performSave($options);
            });
        });
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function performSave(array $options): bool
    {
        $creating = ! $this->exists;
        $previous = $this->original['name'] ?? null;

        $this->prepareForSave();

        if ($creating) {
            $this->prepareForCreate();
        }

        if (! parent::save($options)) {
            return false;
        }

        TagNameRegistry::sync($this);

        if ($creating) {
            EventSwitch::dispatch($this->getConnection(), new TagCreated($this));
        } elseif ($this->wasChanged('name')) {
            EventSwitch::dispatch($this->getConnection(), new TagRenamed($this, is_string($previous) ? $previous : ''));
        }

        return true;
    }

    /**
     * Run a change and, when it fails, put the model back as it was: the
     * transaction undoes the database, but Eloquent has already marked the
     * model saved, and a later save would write names that were rolled back.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function restoringOnFailure(callable $callback)
    {
        $attributes = $this->attributes;
        $original = $this->original;
        $changes = $this->changes;
        $exists = $this->exists;
        $recentlyCreated = $this->wasRecentlyCreated;

        try {
            return $callback();
        } catch (\Throwable $exception) {
            $this->attributes = $attributes;
            $this->original = $original;
            $this->changes = $changes;
            $this->exists = $exists;
            $this->wasRecentlyCreated = $recentlyCreated;

            throw $exception;
        }
    }

    /**
     * Delete the tag, its names and its taggables in one transaction.
     *
     * @return bool|null
     */
    public function delete()
    {
        $deleted = TransactionRunner::once($this->getConnection(), function (): ?bool {
            $deleted = parent::delete();

            if ($deleted === true) {
                // The foreign keys cascade too; deleting here also covers
                // SQLite connections that do not enforce them.
                ModelResolver::taggable()->newQuery()->toBase()->where('tag_id', $this->getKey())->delete();
                ModelResolver::tagName()->newQuery()->toBase()->where('tag_id', $this->getKey())->delete();

                EventSwitch::dispatch($this->getConnection(), new TagDeleted($this));
            }

            return is_bool($deleted) ? $deleted : null;
        });

        return is_bool($deleted) ? $deleted : null;
    }

    /**
     * Laravel Sluggable: the slug column, made from the name.
     *
     * @return array<string, array<string, mixed>>
     */
    public function sluggable(): array
    {
        $options = config('pharaonic.tags.slug', []);
        $options = is_array($options) ? array_intersect_key($options, array_flip([
            'separator', 'on_update', 'max_length', 'ascii_only', 'ascii_lang',
        ])) : [];

        return ['slug' => array_merge($options, ['source' => 'name'])];
    }

    /**
     * The type, or null for an untyped tag.
     *
     * @param  string|null  $value
     */
    public function getTypeAttribute(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }

    public function setTypeAttribute(mixed $value): void
    {
        if ($value !== null && ! is_string($value)) {
            throw new InvalidArgumentException(MessageFormatter::format('invalid_type', [
                'type' => get_debug_type($value),
                'max' => TagTypes::LENGTH,
            ]));
        }

        $this->attributes['type'] = TagTypes::column($value);
    }

    /**
     * Every name the tag answers to: its name, the translations of its name,
     * and its aliases.
     *
     * @return HasMany<TagName, $this>
     */
    public function names(): HasMany
    {
        return $this->hasMany(ModelResolver::tagNameClass(), 'tag_id');
    }

    /**
     * The aliases of the tag, by normalized name: the same order on every database.
     *
     * @return HasMany<TagName, $this>
     */
    public function aliases(): HasMany
    {
        $aliases = $this->names();
        $aliases->getQuery()->where('is_alias', true);
        $aliases->getQuery()->orderBy('normalized');

        return $aliases;
    }

    /**
     * The taggables rows of the tag: one per tagged model.
     *
     * @return HasMany<Taggable, $this>
     */
    public function taggables(): HasMany
    {
        return $this->hasMany(ModelResolver::taggableClass(), 'tag_id');
    }

    /**
     * The models of one class that have the tag.
     *
     * @param  string  $class  a model class
     * @return TagsMorphToMany<Model, $this>
     */
    public function models(string $class): TagsMorphToMany
    {
        if (! is_a($class, Model::class, true)) {
            throw new InvalidArgumentException(MessageFormatter::format('invalid_model_class', ['class' => $class]));
        }

        $model = new $class;
        $taggable = ModelResolver::taggable();

        return (new TagsMorphToMany(
            $model->newQuery(),
            $this,
            'taggable',
            $taggable->getTable(),
            'tag_id',
            'taggable_id',
            $this->getKeyName(),
            $model->getKeyName(),
            null,
            true
        ))->using(get_class($taggable))->withPivot(['id', 'position', 'metadata'])->withTimestamps();
    }

    /**
     * Rename the tag. The new name must not belong to another tag of its type
     *; the old name is forgotten unless it is kept as an alias.
     *
     * @throws \Pharaonic\Laravel\Tags\Exceptions\TagConflictException when another tag has the name
     */
    public function rename(string $name, bool $keepOldNameAsAlias = false): static
    {
        // Not run again on a lost race: the model's own state changes on save.
        $this->restoringOnFailure(function () use ($name, $keepOldNameAsAlias): void {
            TransactionRunner::once($this->getConnection(), function () use ($name, $keepOldNameAsAlias): void {
                $previous = $this->getAttributeFromArray('name');

                TagNameRegistry::writeName($this, $name);
                $this->save();

                if ($keepOldNameAsAlias && is_string($previous) && $previous !== '') {
                    TagNameRegistry::addAlias($this, $previous, null);
                }
            });
        });

        return $this;
    }

    /**
     * Add an alias, so the alias resolves to this tag. Adding an alias the tag
     * already has changes nothing.
     *
     * @throws \Pharaonic\Laravel\Tags\Exceptions\TagConflictException when another tag has the name
     */
    public function addAlias(string $alias, ?string $locale = null): TagName
    {
        return TagNameRegistry::addAlias($this, $alias, $locale);
    }

    /**
     * Remove an alias. True when the tag had it.
     */
    public function removeAlias(string $alias): bool
    {
        return TagNameRegistry::removeAlias($this, $alias);
    }

    /**
     * Move every tagging of this tag to the target, then delete this tag. When
     * a model has both tags, the target's tagging is kept as it is. The aliases
     * of this tag become aliases of the target, and its name too with
     * $keepNameAsAlias; its metadata, position and translations are dropped.
     *
     * @return Tag the target, refreshed
     */
    public function mergeInto(Tag $target, bool $keepNameAsAlias = false): Tag
    {
        return (new MergeTagsAction)->handle($this, $target, $keepNameAsAlias);
    }

    /**
     * Delete the tag only when no model has it. True when this call deleted it.
     */
    public function deleteIfUnused(): bool
    {
        if (! $this->exists) {
            return false;
        }

        return (bool) TransactionRunner::once($this->getConnection(), function (): bool {
            $query = $this->newQuery()->withoutGlobalScopes();
            $query->whereKey($this->getKey());
            RowLocker::lock($query->getQuery());
            $tag = $query->first();

            if (! $tag instanceof Tag || $tag->taggables()->getQuery()->exists()) {
                return false;
            }

            return (bool) $this->delete();
        });
    }

    /**
     * The tags that share the most models with this tag, most shared first,
     * with a `cooccurrences` column. Optionally only through models of one class.
     *
     * @param  class-string<Model>|null  $modelClass
     * @return Builder<Tag>
     */
    public function related(?string $modelClass = null): Builder
    {
        return TagDiscovery::relatedTags($this, $modelClass);
    }

    /**
     * Only tags of the type: null for untyped tags.
     *
     * @param  Builder<Tag>  $query
     */
    public function scopeOfType(Builder $query, ?string $type): void
    {
        if ($type !== self::ANY_TYPE) {
            $query->where($query->qualifyColumn('type'), TagTypes::column($type));
        }
    }

    /**
     * In the global order: position, then name, then key.
     *
     * @param  Builder<Tag>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy($query->qualifyColumn('position'))
            ->orderBy($query->qualifyColumn('name'))
            ->orderBy($query->qualifyColumn($this->getKeyName()));
    }

    /**
     * Tags with a name, translation, alias or slug that contains the term,
     * exact matches first, then names that start with it, then by name.
     *
     * @param  Builder<Tag>  $query
     */
    public function scopeSearch(Builder $query, string $term, ?string $type = self::ANY_TYPE, ?string $locale = null): void
    {
        TagDiscovery::search($query, $term, $type, $locale);
    }

    /**
     * Tags in use, the most used first, with a `taggables_count` column.
     *
     * @param  Builder<Tag>  $query
     */
    public function scopePopular(Builder $query): void
    {
        $query->withCount('taggables')
            ->orderByDesc('taggables_count')
            ->orderBy($query->qualifyColumn('name'))
            ->orderBy($query->qualifyColumn($this->getKeyName()));
    }

    /**
     * Tags no model has.
     *
     * @param  Builder<Tag>  $query
     */
    public function scopeUnused(Builder $query): void
    {
        $query->doesntHave('taggables');
    }

    /**
     * The tag a name resolves to, through names, translations and aliases.
     */
    public static function findByName(string $name, ?string $type = null): ?Tag
    {
        return TagResolver::findByName($name, $type);
    }

    /**
     * The tag a name resolves to, created when there is none.
     */
    public static function findOrCreate(string $name, ?string $type = null): Tag
    {
        $tags = TagResolver::findOrCreate([$name], $type);
        $tag = $tags->first();
        assert($tag instanceof Tag);

        return $tag;
    }

    /**
     * The tags the names resolve to, the missing ones created, in the order of
     * the names and without duplicates. Follows the configured auto_create.
     *
     * @param  iterable<mixed>|string  $names
     * @return Collection<int, Tag>
     */
    public static function bulkCreate(mixed $names, ?string $type = null): Collection
    {
        return TagResolver::findOrCreate($names, $type);
    }

    /**
     * Tag many models at once. Returns how many taggings were created.
     *
     * @param  iterable<Model>|Model  $models
     * @param  array<array-key, mixed>|null  $metadata
     */
    public static function bulkAttach(mixed $models, mixed $tags, ?string $type = null, ?array $metadata = null): int
    {
        return (new AttachTagsAction)->handle(self::modelList($models), $tags, $type, $metadata)['created'];
    }

    /**
     * Untag many models at once. Returns how many taggings were removed.
     *
     * @param  iterable<Model>|Model  $models
     */
    public static function bulkDetach(mixed $models, mixed $tags, ?string $type = self::ANY_TYPE): int
    {
        return (new DetachTagsAction)->handle(self::modelList($models), $tags, $type);
    }

    /**
     * Sync the tags of many models at once.
     *
     * @param  iterable<Model>|Model  $models
     * @param  array<array-key, mixed>|null  $metadata
     * @return array{attached: int, detached: int, updated: int, changes: array<string, array<string, array{attached: Collection<int, Tag>, detached: Collection<int, Tag>, updated: Collection<int, Tag>}>>}
     */
    public static function bulkSync(mixed $models, mixed $tags, ?string $type = self::ANY_TYPE, ?array $metadata = null): array
    {
        return (new SyncTagsAction)->handle(self::modelList($models), $tags, $type, $metadata);
    }

    /**
     * Tags whose name, translation or alias starts with the term, the most
     * used first.
     *
     * @return Collection<int, Tag>
     */
    public static function suggest(string $term, int $limit = 10, ?string $type = self::ANY_TYPE, ?string $locale = null): Collection
    {
        return TagDiscovery::suggest($term, $limit, $type, $locale);
    }

    /**
     * Give the tags the positions 1, 2, 3, ... in the order given, for the
     * ordered() scope. Tags are given as models or integer keys; names are
     * refused, since a name can belong to a tag of every type.
     *
     *
     * @throws InvalidArgumentException for a name or any other value
     */
    public static function reorder(mixed $tags): void
    {
        $keys = [];

        foreach (TagResolver::parse($tags) as $item) {
            if ($item[0] === 'name') {
                throw new InvalidArgumentException(MessageFormatter::format('models_or_keys'));
            }

            $key = $item[0] === 'key' ? $item[1] : $item[1]->getKey();

            if (is_int($key) || is_string($key)) {
                $keys[(string) $key] = $key;
            }
        }

        $model = ModelResolver::tag();

        TransactionRunner::run($model->getConnection(), static function () use ($model, $keys): void {
            $position = 0;

            foreach ($keys as $key) {
                $model->newQuery()->whereKey($key)->toBase()->update(['position' => ++$position]);
            }
        });
    }

    /**
     * Run the callback without dispatching the package events for the changes
     * it makes, and return its result. Scopes nest, the previous state comes
     * back even when the callback throws, and a change made inside the scope
     * stays silent when its transaction commits later.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function withoutTagEvents(callable $callback): mixed
    {
        return EventSwitch::suppress($callback);
    }

    /**
     * @internal
     */
    protected function prepareForCreate(): void
    {
        if ($this->getIncrementing() || $this->getKey() !== null) {
            return;
        }

        $this->setAttribute($this->getKeyName(), ModelResolver::tagKeyType() === 'ulid' ? KeyGenerator::ulid() : KeyGenerator::uuid());
    }

    /**
     * Check the name and type, and refuse a changed type.
     *
     * @internal
     */
    protected function prepareForSave(): void
    {
        if ($this->exists && $this->isDirty('type')) {
            throw new LogicException(MessageFormatter::format('immutable_scope'));
        }

        TagTypes::validate($this->getAttributeFromArray('type'));

        $name = $this->getAttributeFromArray('name');

        // A translated name leaves the column to the package: the name in the
        // current locale, or the first translation.
        if (($name === null || $name === '') && TagNameRegistry::translatesNames($this)) {
            $name = TagNameRegistry::firstTranslatedName($this);
        }

        $display = ModelResolver::normalizer()->display(is_string($name) ? $name : '');

        if ($display === '' || ModelResolver::normalizer()->normalize($display) === '') {
            throw new InvalidArgumentException(MessageFormatter::format('invalid_name'));
        }

        if (mb_strlen($display) > TagNameRegistry::NAME_LENGTH) {
            throw new InvalidArgumentException(MessageFormatter::format('name_too_long', ['max' => TagNameRegistry::NAME_LENGTH]));
        }

        $this->attributes['name'] = $display;
    }

    /**
     * @param  iterable<mixed>|Model  $models
     * @return list<Model>
     */
    private static function modelList(mixed $models): array
    {
        if ($models instanceof Model) {
            return [$models];
        }

        $list = [];

        foreach ($models as $model) {
            if (! $model instanceof Model) {
                throw new InvalidArgumentException(MessageFormatter::format('invalid_taggable', ['type' => get_debug_type($model)]));
            }

            $list[] = $model;
        }

        return $list;
    }
}
