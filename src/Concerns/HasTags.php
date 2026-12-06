<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Pharaonic\Laravel\Tags\Actions\AttachTagsAction;
use Pharaonic\Laravel\Tags\Actions\DetachTagsAction;
use Pharaonic\Laravel\Tags\Actions\SyncTagsAction;
use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Tags\Relations\TagsMorphToMany;
use Pharaonic\Laravel\Tags\Support\ModelResolver;
use Pharaonic\Laravel\Tags\Support\TagDiscovery;
use Pharaonic\Laravel\Tags\Support\TaggableLinks;
use Pharaonic\Laravel\Tags\Support\TagResolver;
use Pharaonic\Laravel\Tags\Support\TagScopes;
use Pharaonic\Laravel\Tags\Support\TagTypes;
use Pharaonic\Laravel\Tags\Support\TransactionRunner;

/**
 * Tags for an Eloquent model.
 *
 * Tags are given as names (strings, never read as keys), Tag models, integer
 * keys of tags with integer keys, or arrays and collections of these.
 *
 * The type argument: writes that create tags (attach) resolve names in the
 * type given, untyped when omitted. Reads, detach, sync and clear take
 * Tag::ANY_TYPE when it is omitted: every type; null means untyped tags only.
 *
 * @mixin Model
 */
trait HasTags
{
    /**
     * Detach the tags of a deleted model, as pharaonic.tags.cleanup_on_* say.
     */
    public static function bootHasTags(): void
    {
        static::deleted(static function (Model $model): void {
            $soft = method_exists($model, 'isForceDeleting') && ! $model->isForceDeleting();
            $key = $soft ? 'cleanup_on_soft_delete' : 'cleanup_on_force_delete';

            if (! (bool) config('pharaonic.tags.'.$key, ! $soft)) {
                return;
            }

            $copy = clone $model;
            $copy->exists = true;
            [$type, $id] = TaggableLinks::morph($copy);

            ModelResolver::taggable()->newQuery()->toBase()
                ->where('taggable_type', $type)
                ->where('taggable_id', $id)
                ->delete();
        });
    }

    /**
     * The model's tags, in the model's order (position, then when attached),
     * with the tagging's position and metadata on `pivot`.
     *
     * @return TagsMorphToMany<Tag, $this>
     */
    public function tags(): TagsMorphToMany
    {
        $tag = ModelResolver::tag();
        $taggable = ModelResolver::taggable();
        $table = $taggable->getTable();

        $relation = new TagsMorphToMany(
            $tag->newQuery(),
            $this,
            'taggable',
            $table,
            'taggable_id',
            'tag_id',
            $this->getKeyName(),
            $tag->getKeyName(),
            'tags',
            false
        );

        $relation->using(get_class($taggable))->withPivot(['id', 'position', 'metadata'])->withTimestamps();
        $relation->getQuery()->orderBy($table.'.position');
        $relation->getQuery()->orderBy($table.'.id');

        return $relation;
    }

    /**
     * The model's tags of a type (null for untyped tags), from the loaded
     * tags relation, loading it when it is not loaded.
     *
     * @return Collection<int, Tag>
     */
    public function tagsOfType(?string $type): Collection
    {
        $column = TagTypes::column($type);

        return new Collection(array_values(array_filter($this->loadedTags(), static function (Tag $tag) use ($column): bool {
            return TagTypes::of($tag) === $column;
        })));
    }

    /**
     * Attach a tag, created when the name is unknown and the policy allows it.
     * Attaching a tag the model has keeps it where it is; given metadata
     * replaces the tagging's metadata.
     *
     * @param  Tag|string|int  $tag
     * @param  array<array-key, mixed>|null  $metadata
     */
    public function attachTag(mixed $tag, ?string $type = null, ?array $metadata = null): Tag
    {
        $tags = $this->attachTags([$tag], $type, $metadata);
        $first = $tags->first();
        assert($first instanceof Tag);

        return $first;
    }

    /**
     * Attach tags, in the order given, after the model's other tags. Returns
     * the tags given, resolved.
     *
     * @param  array<array-key, mixed>|null  $metadata
     * @return Collection<int, Tag>
     */
    public function attachTags(mixed $tags, ?string $type = null, ?array $metadata = null): Collection
    {
        return new Collection((new AttachTagsAction)->handle([$this], $tags, $type, $metadata)['tags']);
    }

    /**
     * Detach a tag. True when the model had it.
     *
     * @param  Tag|string|int  $tag
     */
    public function detachTag(mixed $tag, ?string $type = Tag::ANY_TYPE): bool
    {
        return $this->detachTags([$tag], $type) > 0;
    }

    /**
     * Detach tags. Returns how many the model lost.
     */
    public function detachTags(mixed $tags, ?string $type = Tag::ANY_TYPE): int
    {
        return (new DetachTagsAction)->handle([$this], $tags, $type);
    }

    /**
     * Make the tags the model's tags within the type (every type when it is
     * omitted): missing ones are attached, others detached.
     *
     * @param  array<array-key, mixed>|null  $metadata
     * @return array{attached: Collection<int, Tag>, detached: Collection<int, Tag>, updated: Collection<int, Tag>}
     */
    public function syncTags(mixed $tags, ?string $type = Tag::ANY_TYPE, ?array $metadata = null): array
    {
        $result = (new SyncTagsAction)->handle([$this], $tags, $type, $metadata);
        [$morphType, $key] = TaggableLinks::morph($this);

        return $result['changes'][$morphType][(string) $key] ?? [
            'attached' => new Collection,
            'detached' => new Collection,
            'updated' => new Collection,
        ];
    }

    /**
     * Detach every tag of the type (every tag when it is omitted). Returns how
     * many the model lost.
     */
    public function clearTags(?string $type = Tag::ANY_TYPE): int
    {
        return (new DetachTagsAction)->handle([$this], null, $type);
    }

    /**
     * Whether the model has the tag.
     *
     * @param  Tag|string|int  $tag
     */
    public function hasTag(mixed $tag, ?string $type = Tag::ANY_TYPE): bool
    {
        return $this->hasAnyTags([$tag], $type);
    }

    /**
     * Whether the model has at least one of the tags.
     */
    public function hasAnyTags(mixed $tags, ?string $type = Tag::ANY_TYPE): bool
    {
        $groups = TagScopes::groups($tags, $type);

        foreach ($groups as $keys) {
            if ($this->hasOneOf($keys)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the model has every one of the tags. True for an empty list.
     */
    public function hasAllTags(mixed $tags, ?string $type = Tag::ANY_TYPE): bool
    {
        foreach (TagScopes::groups($tags, $type) as $keys) {
            if (! $this->hasOneOf($keys)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Put the given tags first, in this order; the model's other tags follow
     * in their current order.
     */
    public function reorderTags(mixed $tags): void
    {
        $order = [];

        foreach (TagScopes::groups($tags, Tag::ANY_TYPE) as $keys) {
            foreach ($keys as $key) {
                $order[TagResolver::keyString($key)] = true;
            }
        }

        $connection = ModelResolver::taggable()->getConnection();
        $model = $this;

        TransactionRunner::run($connection, static function () use ($connection, $model, $order): void {
            [, $key] = TaggableLinks::morph($model);
            TaggableLinks::lock($connection, [(string) $key => $model]);

            $links = TaggableLinks::current([(string) $key => $model])[(string) $key] ?? [];

            uasort($links, static function (array $a, array $b): int {
                return [$a['position'], $a['id']] <=> [$b['position'], $b['id']];
            });

            $ordered = [];

            foreach (array_keys($order) as $tagKey) {
                if (isset($links[$tagKey])) {
                    $ordered[] = $links[$tagKey];
                    unset($links[$tagKey]);
                }
            }

            $position = 0;

            foreach (array_merge($ordered, array_values($links)) as $link) {
                if ($link['position'] !== ++$position) {
                    ModelResolver::taggable()->newQuery()->toBase()->where('id', $link['id'])->update(['position' => $position]);
                }
            }
        });

        $this->unsetRelation('tags');
    }

    /**
     * Models of this class that share tags (of the type) with this one, the
     * most shared first, with a `shared_tags_count` column and, with
     * $similarity, a `similarity` column (the Jaccard index) ordered first.
     *
     * @return Builder<$this>
     */
    public function relatedModels(?string $type = Tag::ANY_TYPE, bool $similarity = false): Builder
    {
        return TagDiscovery::relatedModels($this, $type, $similarity);
    }

    /**
     * Models with at least one of the tags.
     *
     * @param  Builder<static>  $query
     */
    public function scopeWithAnyTags(Builder $query, mixed $tags, ?string $type = Tag::ANY_TYPE): void
    {
        TagScopes::withAny($query, $tags, $type);
    }

    /**
     * Models with every one of the tags.
     *
     * @param  Builder<static>  $query
     */
    public function scopeWithAllTags(Builder $query, mixed $tags, ?string $type = Tag::ANY_TYPE): void
    {
        TagScopes::withAll($query, $tags, $type);
    }

    /**
     * Models with none of the tags.
     *
     * @param  Builder<static>  $query
     */
    public function scopeWithoutTags(Builder $query, mixed $tags, ?string $type = Tag::ANY_TYPE): void
    {
        TagScopes::without($query, $tags, $type);
    }

    /**
     * Models without any tag (of the type).
     *
     * @param  Builder<static>  $query
     */
    public function scopeWithoutAnyTags(Builder $query, ?string $type = Tag::ANY_TYPE): void
    {
        TagScopes::withoutAny($query, $type);
    }

    /**
     * Add a `tags_count` column with how many tags (of the type) each model has.
     *
     * @param  Builder<static>  $query
     */
    public function scopeWithTagsCount(Builder $query, ?string $type = Tag::ANY_TYPE): void
    {
        TagScopes::withCount($query, $type);
    }

    /**
     * Whether an unknown name creates a new tag for this model. Override it
     * to attach existing tags only.
     */
    public function autoCreatesTags(): bool
    {
        return (bool) config('pharaonic.tags.policy.auto_create', true);
    }

    /**
     * Whether the model has one of the tag keys: from the loaded tags relation
     * when it is loaded, from the database otherwise.
     *
     * @param  list<int|string>  $keys
     */
    private function hasOneOf(array $keys): bool
    {
        if ($keys === [] || ! $this->exists) {
            return false;
        }

        $wanted = [];

        foreach ($keys as $key) {
            $wanted[TagResolver::keyString($key)] = true;
        }

        if ($this->relationLoaded('tags')) {
            foreach ($this->loadedTags() as $tag) {
                if (isset($wanted[TagResolver::keyString($tag->getKey())])) {
                    return true;
                }
            }

            return false;
        }

        [$type, $id] = TaggableLinks::morph($this);

        return ModelResolver::taggable()->newQuery()->toBase()
            ->where('taggable_type', $type)
            ->where('taggable_id', $id)
            ->whereIn('tag_id', $keys)
            ->exists();
    }

    /**
     * The tags relation, loaded when it is not.
     *
     * @return list<Tag>
     */
    private function loadedTags(): array
    {
        $tags = $this->getRelationValue('tags');
        $list = [];

        foreach ($tags instanceof Collection ? $tags->all() : [] as $tag) {
            if ($tag instanceof Tag) {
                $list[] = $tag;
            }
        }

        return $list;
    }
}
