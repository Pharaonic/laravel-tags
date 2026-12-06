---
name: tags-development
description: Tag Eloquent models with pharaonic/laravel-tags, covering the HasTags trait, typed and untyped tags, normalized names, aliases, renames and merges, the auto_create policy, metadata and order, query scopes, search, suggestions, related models, bulk operations, events, pruning and testing. Use when adding tags, categories or labels to models, filtering or counting models by tag, building tag autocomplete or related content, cleaning up duplicate tags, or testing code that tags.
---

# Laravel Tags Development

## When to use this skill

Use this skill when a model gets tags (posts, products, courses), when filtering or counting models by tag, when building a tag autocomplete, a tag cloud or "related posts", when renaming, aliasing or merging tags, or when testing code that tags.

## Setup

- `composer require pharaonic/laravel-tags`, then `php artisan migrate`: the provider is auto-discovered and the migrations create the `tags`, `tag_names` and `taggables` tables.
- `php artisan vendor:publish --tag=tags-config` creates `config/pharaonic/tags.php`; `--tag=tags-migrations` and `--tag=tags-translations` copy the migrations and the English and Arabic messages (namespace `tags`).
- Set `tables`, `tag_key_type` and `key_type` before migrating: the migrations read them, and changing them later does not change the tables.

```php
use Illuminate\Database\Eloquent\Model;
use Pharaonic\Laravel\Tags\Concerns\HasTags;

class Post extends Model
{
    use HasTags;
}
```

## Configuration

| Key | Default | Meaning |
| --- | --- | --- |
| `pharaonic.tags.connection` | `null` | Connection of the three tables; the tagged models' tables must be in the same database. |
| `pharaonic.tags.models` | package models | `tag`, `tag_name`, `taggable`: the package model or a subclass. |
| `pharaonic.tags.tables` | `tags`, `tag_names`, `taggables` | Table names, read by the migrations. |
| `pharaonic.tags.tag_key_type` | `integer` | `integer`, `uuid` (version 7) or `ulid` keys for tags. |
| `pharaonic.tags.key_type` | `integer` | Key of the tagged models: `integer`, `uuid`, `ulid` or `string` (models with different key types). |
| `pharaonic.tags.events` | `true` | Dispatch the package events. |
| `pharaonic.tags.normalizer` | `TagNameNormalizer` | A `Contracts\TagNormalizer` that turns a name into its identity. |
| `pharaonic.tags.slug` | `on_update => false` | Laravel Sluggable options for the `slug` column. |
| `pharaonic.tags.policy.auto_create` | `true` | Create a tag for an unknown name, or refuse it. |
| `pharaonic.tags.cleanup_on_soft_delete` | `false` | Detach the tags when a model is soft deleted. |
| `pharaonic.tags.cleanup_on_force_delete` | `true` | Detach the tags on a force delete or a delete without SoftDeletes. |

## Tagging a model

`$tags` is a name, a `Tag` model, an integer key, or an array or collection of these.

```php
$post->attachTag('Laravel');                         // Tag
$post->attachTags(['Laravel', 'PHP']);               // Collection of the tags given, resolved
$post->attachTag('Laravel', 'framework', ['weight' => 3]); // type and pivot metadata
$post->detachTag('php');                             // bool: whether the post had it
$post->detachTags(['pest', 'unknown']);              // int: how many the post lost
$post->syncTags(['Laravel', 'Livewire']);            // ['attached' => Collection, 'detached' => Collection, 'updated' => Collection]
$post->clearTags();                                  // int
$post->reorderTags(['php', 'laravel']);              // these first, the rest after them

$post->tags;                                         // in the post's order, pivot: id, position, metadata
$post->tagsOfType('framework');                      // from the loaded relation; null for untyped
$post->hasTag('LARAVEL');                            // bool
$post->hasAnyTags(['vue', 'livewire']);
$post->hasAllTags(['laravel', 'php']);               // true for an empty list
```

- Attaching a tag the model has keeps its position. Metadata given again replaces the stored metadata; attaching without metadata keeps it. A sync reports the taggings whose metadata changed under `updated`.
- The writes need a saved model and throw `InvalidArgumentException` for an unsaved one, an invalid type or invalid metadata.

## Types

| Method | Type omitted | `null` | `'topic'` |
| --- | --- | --- | --- |
| `attachTag()`, `attachTags()`, `Tag::findOrCreate()`, `Tag::findByName()` | untyped | untyped | the type |
| `detachTag(s)()`, `syncTags()`, `clearTags()`, `hasTag()`, `hasAnyTags()`, `hasAllTags()` and the scopes | every type (`Tag::ANY_TYPE`) | untyped only | the type |

A type is a non-empty string of up to 64 characters without surrounding spaces, never `'*'`. A saved tag's type cannot change. `$tag->type` is `null` for an untyped tag.

## Names, aliases and merges

- A name is stored as written, trimmed and with whitespace collapsed; its identity is the normalized form (Unicode NFKC and full case folding), so `'Straße'` and `'STRASSE'` are one tag. Accents are kept: `'café'` and `'cafe'` are two tags.
- `Tag::findByName('CAFÉ SOCIETY')` finds through names, translations and aliases; never query `name` directly.

```php
use Pharaonic\Laravel\Tags\Models\Tag;

$tag = Tag::findOrCreate('JavaScript');      // follows auto_create
$tag->addAlias('JS');                        // TagName; addAlias('ecmascript', 'en') with a locale
$tag->removeAlias('js');                     // bool
$tag->aliases;                               // TagName models, by normalized name
$tag->rename('JavaScript (ES)');             // the old name is forgotten
$tag->rename('JS', true);                    // the old name stays as an alias

Tag::findByName('js')->mergeInto($tag, true); // moves the taggings, deletes the source, keeps its names as aliases
$tag->deleteIfUnused();                      // bool
```

A name, alias or translation that belongs to another tag of the same type throws `TagConflictException`. Merging a tag into itself or into another type throws `InvalidArgumentException`.

## Policy

```php
class Article extends Model
{
    use HasTags;

    public function autoCreatesTags(): bool
    {
        return false; // attach existing tags only
    }
}
```

An unknown name then throws `TagPolicyException` and nothing of the write is saved. `Tag::findOrCreate()` and `Tag::bulkCreate()` follow the configured `auto_create`. Validate limits and lengths in your own request validation (`'tags' => 'array|max:5'`, `'tags.*' => 'string|max:40'`).

## Querying

```php
Post::withAnyTags(['laravel', 'php'])->get();       // at least one
Post::withAllTags(['laravel', 'php'])->get();       // every one; [] keeps every model
Post::withoutTags(['draft'])->get();                // none of them
Post::withoutAnyTags()->get();                      // no tag at all
Post::withTagsCount()->get();                       // tags_count
Post::withAnyTags('laravel', 'framework')->get();   // in one type
Post::with('tags')->get();                          // eager loading

Tag::query()->ofType('topic')->get();
Tag::query()->ordered()->get();                     // by global position, then name
Tag::query()->popular()->limit(10)->get();          // taggables_count, most used first
Tag::query()->unused()->get();
$tag->models(Post::class)->latest()->paginate();
```

`withAnyTags([])` matches no model: add an optional filter only when its input is filled.

## Search, suggestions and related content

```php
Tag::query()->search('lara')->get();                // names, translations, aliases and slugs; exact first
Tag::query()->search('lara', 'topic', 'en')->get(); // in a type and a locale
Tag::suggest('lar');                                // up to 10, prefix matches, most used first
Tag::suggest('lar', 5, 'topic', 'en');
$tag->related()->limit(10)->get();                  // co-occurring tags with cooccurrences
$tag->related(Post::class)->get();
$post->relatedModels()->limit(5)->get();            // same class, shared_tags_count
$post->relatedModels(Tag::ANY_TYPE, true)->limit(5)->get(); // plus similarity (0 to 1)
```

`relatedModels()` returns a query of the model's class: add `where()` and `limit()` before `get()`.

## Order and metadata

```php
$post->attachTag('Laravel', null, ['source' => 'editor']);
$post->tags->first()->pivot->metadata;              // ['source' => 'editor']
Tag::query()->create(['name' => 'PHP', 'metadata' => ['color' => '#777bb3']]);
Tag::reorder([$php, $laravel]);                     // global positions 1, 2; other tags keep 0
```

## Bulk operations

```php
Tag::bulkCreate(['Laravel', 'PHP', 'laravel']);     // 2 tags, in order
Tag::bulkAttach($posts, ['featured']);               // int: taggings created
Tag::bulkDetach($posts, ['draft']);                  // int: taggings removed
$result = Tag::bulkSync($posts, ['news', 'laravel']);
$result['attached'];                                 // int, also detached and updated
$result['changes'][$post->getMorphClass()][$post->getKey()]['attached']; // Collection
```

`$posts` is a model, an array or a collection of saved models of any classes.

## Events

All in `Pharaonic\Laravel\Tags\Events`: `TagCreated`, `TagRenamed`, `TagDeleted`, `TagsMerged`, `TagAliasAdded`, `TagAliasRemoved`, `TagsAttached` (`$model`, `$tags`), `TagsDetached`, `TagsSynced` (`$model`, `$attached`, `$detached`, `$updated`).

- Dispatched after the outermost transaction on the tags connection commits, never for a rolled-back change; outside a transaction right after the write.
- A sync dispatches `TagsSynced` only. A call that changed nothing dispatches nothing.
- `Tag::withoutTagEvents(fn () => Tag::bulkAttach($posts, ['imported']))` keeps the changes made in the callback silent, even when their transaction commits later.

## Deletes and pruning

- Deleting a model detaches its tags; a soft delete keeps them unless `cleanup_on_soft_delete` is on, so a restored model keeps its tags.
- Mass deletes (`Post::query()->delete()`) fire no model events and leave taggings behind. `php artisan tags:prune` reports them and unused tags; `--apply` deletes, `--orphans` or `--unused` limits it.

## Concurrency

Unique indexes keep one tag per type and normalized name, and one tagging per model and tag, even when two requests write at once. A write that opens its own transaction runs again after a deadlock or similar lost race; inside your transaction the error reaches you, so pass attempts to `DB::transaction($callback, 3)` when you wrap tag writes.

## Testing

- Use the package API in tests as in the application; `RefreshDatabase` works, and its test transaction does not delay the events.
- `Event::fake([TagsAttached::class])` then `Event::assertDispatched(TagsAttached::class, fn ($event) => $event->tags->pluck('name')->all() === ['laravel'])`.
- Inside `DB::transaction()` the events wait for the commit: assert after the transaction closure returns.
- Compare names through `Tag::findByName()` or `pluck('name')`, and keys as strings when `tag_key_type` is `uuid` or `ulid`.
