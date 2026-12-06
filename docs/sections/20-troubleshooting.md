## Troubleshooting

### "The table [tags] already exists"

The migrations refuse to run over existing `tags` or `taggables` tables, which `pharaonic/laravel-taggable` and `spatie/laravel-tags` also use. Rename the old tables first (see the [Upgrade Guide](#upgrade-guide)), or set other names in `pharaonic.tags.tables`.

### The same name gives a second tag

Names are the same tag only within one type: `php` untyped and `php` of type `language` are two tags. Check the type you pass. Names are compared after normalization (case, width, spacing), so `PHP`, `php` and ` php ` are one tag, while `php7` and `php 7` are two, and so are `cafe` and `café`: accents and diacritics count, on every database.

### `detachTag()` or `hasTag()` finds a tag of another type

Reads, detach, sync and clear take every type when the type is omitted. Pass `null` for untyped tags only, or the type:

```php
$post->detachTag('php', null);        // untyped only
$post->detachTag('php', 'language');  // that type only
```

### "The tag key [...] is not an integer"

Integers are tag keys and strings are names; tags with UUID or ULID keys must be given as `Tag` models. A numeric string such as `'42'` is a name.

### "The morph type of [...] is longer than 191 characters"

Register a short alias with `Relation::morphMap()`; see [Key Types and Morph Maps](#key-types-and-morph-maps).

### A `TagPolicyException` on attach

A name has no tag and `auto_create` is off for the model. Attach existing tags only, or turn `auto_create` on. See [Policies](#policies).

### "The tags changed while this operation ran"

A `RetryableWriteException` reached your code. The package runs a write again after a lost race only when it opened the transaction; inside your own `DB::transaction()` the error goes to you. Catch it and run your whole transaction again; `DB::transaction($callback, $attempts)` does not retry it, because Laravel retries only the deadlocks it recognizes.

### Events are not dispatched

Package events are dispatched after the outermost commit on the tags connection, and dropped on a rollback. Check that `pharaonic.tags.events` is `true` and that the code does not run inside `Tag::withoutTagEvents()`. In tests that wrap each test in a transaction, see [Events](#events).

### Taggings of deleted models remain

Mass deletes (`Post::query()->delete()`) fire no model events, so their taggings stay. Run `php artisan tags:prune --orphans --apply`, for example from the scheduler.
