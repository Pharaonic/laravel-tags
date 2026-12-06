## Metadata and Ordering

### Tagging metadata

Each tagging can carry a JSON array, on the pivot.

```php
$post->attachTag('Laravel', null, ['weight' => 3, 'source' => 'editor']);

$post->tags->first()->pivot->metadata;      // ["source" => "editor", "weight" => 3]
```

Giving metadata again replaces it; attaching without metadata keeps what is stored. `syncTags($tags, $type, $metadata)` sets the metadata of every given tag and reports the taggings whose metadata changed under `updated`. Metadata that cannot be encoded as JSON throws `InvalidArgumentException`.

The tag itself has a `metadata` array too:

```php
Tag::query()->create(['name' => 'PHP', 'metadata' => ['color' => '#777bb3']]);
```

### A model's order

A model keeps its tags in the order they were attached; `$post->tags` and `pivot->position` follow it. A sync keeps the order of the tags it keeps and adds new ones at the end.

```php
$post->reorderTags(['php', 'laravel']);     // these first, the rest after them
```

### The global order

```php
Tag::reorder([$php, $laravel]);             // positions 1, 2 (models or integer keys)
Tag::query()->ordered()->get();             // by position, then name
```
