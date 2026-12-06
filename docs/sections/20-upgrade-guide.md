## Upgrade Guide

This is the first release of `pharaonic/laravel-tags`, so a new installation needs no upgrade steps. It replaces `pharaonic/laravel-taggable`, and the tables below map the code of both `pharaonic/laravel-taggable` and `spatie/laravel-tags` to this package.

The data is not imported. Both packages use the tables `tags` and `taggables`, which this package also creates: rename or drop the old tables before running the migrations, or set other names in `pharaonic.tags.tables`.

### From pharaonic/laravel-taggable

| laravel-taggable | laravel-tags |
| --- | --- |
| `use Pharaonic\Laravel\Taggable\Traits\Taggable;` | `use Pharaonic\Laravel\Tags\Concerns\HasTags;` |
| `$post->tag($tags)` | `$post->attachTags($tags)` |
| `$post->detag($tags)` | `$post->detachTags($tags)` |
| `$post->syncTags($tags)` | `$post->syncTags($tags)` |
| `$post->tags` | `$post->tags` |
| `Tag::popular()` | `Tag::popular()` |
| `config('Pharaonic.taggable.children')` relations | `$tag->models(Post::class)` |
| Tag models and keys only | Names too: `$post->attachTags(['php', 'laravel'])` |

The new methods return values (the tags, counts or changes) instead of the model, so calls cannot be chained. Tag names are no longer translated by default; a custom tag model can translate names (see [Translations](#translations)).

### From spatie/laravel-tags

| spatie/laravel-tags | laravel-tags |
| --- | --- |
| `use Spatie\Tags\HasTags;` | `use Pharaonic\Laravel\Tags\Concerns\HasTags;` |
| `attachTag()`, `attachTags()`, `detachTag()`, `detachTags()`, `syncTags()` | Same names |
| `syncTagsWithType($tags, $type)` | `syncTags($tags, $type)` |
| `tagsWithType($type)` | `tagsOfType($type)` |
| `hasTag($tag, $type)` | `hasTag($tag, $type)` |
| `withAnyTags()`, `withAllTags()`, `withoutTags()` | Same names |
| `withAnyTagsOfAnyType($tags)`, `withAllTagsOfAnyType($tags)` | `withAnyTags($tags)`, `withAllTags($tags)` |
| `Tag::findOrCreate($name, $type)` | `Tag::findOrCreate($name, $type)` (one name; `Tag::bulkCreate()` for many) |
| `Tag::findFromString($name, $type)` | `Tag::findByName($name, $type)` |
| `Tag::withType($type)`, `Tag::getWithType($type)` | `Tag::ofType($type)`, `Tag::ofType($type)->get()` |
| `Tag::containing($term)` | `Tag::search($term)` |
| `Tag::ordered()` | `Tag::ordered()` |
| `$post->tags = [...]` | `$post->syncTags([...])` |

Two behaviors differ:

- **Omitted types.** spatie treats an omitted type as untyped tags only in detach and in `withAnyTags()` and `withAllTags()`. Here reads, detach, sync and clear take every type; pass `null` to keep the old meaning.
- **Return values.** The write methods return the tags, a count or the changes, not the model.
