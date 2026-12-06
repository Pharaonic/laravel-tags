# Maintaining This Package

This file records package-specific maintainer facts that are safe to keep in the public repository.

## Purpose

Tags for any Eloquent model through the `HasTags` trait: typed and untyped tags, normalized names with aliases and translations, the `auto_create` policy, ordering, metadata, search, suggestions, and related tags and models. Three tables: `tags`, `tag_names` (every name a tag answers to) and `taggables` (one row per tagged model). It replaces `pharaonic/laravel-taggable`.

## Supported Laravel lines

One branch per Laravel major, from `6.x` to the newest major. Each line's PHP range, `illuminate/*` constraint, and tools follow the Pharaonic Laravel line table. `6.x` runs PHPUnit; later lines run Pest.

## Core library

None. `pharaonic/laravel-sluggable` (required) makes the slugs; `pharaonic/laravel-translatable` (optional, suggested) translates tag names through a custom tag model. The package never references a Translatable class: it calls Translatable's methods by name when the tag model has them (`Support\TagNameRegistry`), and `tests/Feature/OptionalDependencyTest.php` runs it in a process that cannot load Translatable.

`symfony/polyfill-intl-normalizer` is a runtime dependency: name identity needs Unicode normalization (NFC, NFKC) with or without `ext-intl`.

## Public API invariants

Configuration keys (`pharaonic.tags.*`), publish tags, and registered Blade, Artisan, macro, and validation names are public API.

- Configuration: `connection`, `models.{tag,tag_name,taggable}`, `tables.{tags,tag_names,taggables}`, `tag_key_type` (`integer`, `uuid`, `ulid`), `key_type` (`integer`, `uuid`, `ulid`, `string`), `events`, `normalizer`, `slug`, `policy.auto_create`, `cleanup_on_soft_delete`, `cleanup_on_force_delete`.
- Publish tags: `pharaonic`, `laravel-tags`, `pharaonic-config`, `tags-config`, `pharaonic-migrations`, `tags-migrations`, `pharaonic-translations`, and `tags-translations`. The configuration publishes to `config/pharaonic/tags.php`.
- Translations: `resources/lang/{en,ar}/messages.php`, namespace `tags`; the keys are public API.
- Artisan: `tags:prune`, a dry run unless `--apply` is given, exit code 0 or 1.
- `Concerns\HasTags`: `tags()`, `tagsOfType()`, `attachTag()`, `attachTags()`, `detachTag()`, `detachTags()`, `syncTags()`, `clearTags()`, `hasTag()`, `hasAnyTags()`, `hasAllTags()`, `reorderTags()`, `relatedModels()`, `autoCreatesTags()`, and the scopes `withAnyTags`, `withAllTags`, `withoutTags`, `withoutAnyTags`, `withTagsCount`.
- `Models\Tag`: the constant `ANY_TYPE` (`'*'`); `names()`, `aliases()`, `taggables()`, `models()`, `rename()`, `addAlias()`, `removeAlias()`, `mergeInto()`, `deleteIfUnused()`, `related()`; the scopes `ofType`, `ordered`, `search`, `popular`, `unused`; the static `findByName()`, `findOrCreate()`, `bulkCreate()`, `bulkAttach()`, `bulkDetach()`, `bulkSync()`, `suggest()`, `reorder()`, `withoutTagEvents()`. `Models\TagName` and `Models\Taggable`.
- Input: a string is always a name, an integer always a tag key (integer tag keys only), a `Tag` a tag; tags with UUID or ULID keys are given as models. A type of `null` means untyped; attach writes untyped tags when the type is omitted, while reads, detach, sync and clear take `Tag::ANY_TYPE` (every type).
- `syncTags()` returns `attached`, `detached` and `updated` collections; `bulkSync()` returns the counts and `changes`, by morph type and then model key.
- Contracts: `TagNormalizer` (`display()`, `normalize()`).
- Events, all dispatched after the outermost commit: `TagCreated`, `TagRenamed`, `TagDeleted`, `TagsMerged`, `TagAliasAdded`, `TagAliasRemoved`, `TagsAttached`, `TagsDetached`, `TagsSynced`.
- Exceptions: `TagConflictException`, `TagPolicyException`, `RetryableWriteException`.
- `Support\*`, `Actions\*` and `Relations\TagsMorphToMany` are internal, except `Support\TagNameNormalizer`: it is the default `normalizer` named in the configuration, so its class name and its `display()`/`normalize()` behavior are public API (it can be extended or referenced).

## Package-specific constraints

- The migrations `2026_12_05_000001_create_pharaonic_tags_table.php`, `..._000002_create_pharaonic_tag_names_table.php` and `..._000003_create_pharaonic_taggables_table.php` (classes `CreatePharaonicTagsTable`, `CreatePharaonicTagNamesTable`, `CreatePharaonicTaggablesTable`) never change; later schema changes go in new migrations. Their shared column helpers live in `Support\TagTables`. Each refuses to run over an existing table: `pharaonic/laravel-taggable` and `spatie/laravel-tags` both use `tags` and `taggables`.
- Identity lives in `tag_names`: its unique `(type, normalized)` index holds every name, translation and alias of every tag, so a name belongs to one tag of a type even under concurrent writes, and an alias can never be circular (an alias is a name, not a tag). This replaces the separate `tag_aliases` table the original design proposed.
- On MySQL and MariaDB the identity columns (`type`, `normalized`, `slug`, `taggable_type`, a string `taggable_id`) use the binary collation of the connection's charset, so the database compares what `TagNameNormalizer` decides: a case- and accent-insensitive collation would make `café` and `cafe`, or `PHP` and `php`, one. The other drivers compare exactly.
- Untyped tags store the empty string in `type`, never NULL, so the unique indexes hold for them. The API turns `''` back into `null`, and refuses `''` and `'*'` as types.
- `tags.name` always holds the canonical name, also for a tag model that translates `name` with Translatable (table strategy); every translation is written to `tag_names` with its locale. A tag's own names are rewritten in `Tag::save()`, aliases only by `addAlias()`, `removeAlias()`, `rename(..., true)` and merges.
- Names are compared by `TagNameNormalizer::normalize()`: NFC, control and format characters to spaces, whitespace collapsed, then NFKC, full Unicode case folding (`MB_CASE_FOLD`) and NFKC again. Changing it changes which names are the same tag: a breaking change, and stored `normalized` values would need rewriting.
- Slugs come from Sluggable, which checks uniqueness across the whole table and has no per-type scope: the same name in two types gets `php` and `php-2`. The database index is unique on `slug`. A Sluggable `scope` option would allow per-type slugs; that change belongs to Sluggable.
- The tag's checks, names and events run in `Tag::save()` and `Tag::delete()`, never in model event listeners: `Event::fake()` and `withoutEvents()` silence model events, and must not skip a tag's names. Sluggable still makes the slug from the `saving` event.
- Writes (attach, detach, sync, aliases, merges) run in `Support\TransactionRunner`, which opens and closes the transaction itself rather than with Laravel's `transaction()`. When it opened the transaction, a lost race (SQLSTATE `40001`, `40P01`, MySQL 1213 or 1205, MariaDB 1020, SQLite busy) or a `RetryableWriteException` runs it again, up to 5 runs with a 5 to 20 ms jittered pause times the run number; inside a caller's transaction it runs once in a savepoint and the error reaches the caller. MySQL and MariaDB end the whole transaction on a deadlock or error 1020, so a failed rollback to the savepoint rolls back the rest and resets the connection's level (`setPdo()`); Laravel 6 to 8 would otherwise report `SAVEPOINT ... does not exist`. Errors are classified from SQLSTATE and driver codes, never from a message that carries bindings.
- Each write locks the tagged models' rows first (`FOR UPDATE`; on SQLite a write that takes the database lock), so positions are computed by one writer at a time per model. Bulk calls work in chunks of 500 models of one class, one transaction per chunk: a failure leaves earlier chunks written.
- A merge locks both tag rows in key order, keeps the target's tagging of a model that has both, moves the source's names (as aliases with `keepNameAsAlias`), deletes the source through Eloquent with package events suppressed, and dispatches `TagsMerged` alone.
- Row locks go through `Support\RowLocker::lock()`: SQLite has no row locks, and a SQLite transaction that reads before it writes fails ("database is locked") instead of waiting, so there the transaction first takes the database's write lock with a write that changes nothing. Worker processes in the tests run with `display_errors=stderr`, so a deprecation printed by a dependency does not reach the output the test reads.
- With `key_type` `string`, keys are stored as strings and the model key is compared as a string (`Support\ConnectionInspector::keyAsString()`): `CAST(key AS TEXT)` on PostgreSQL, which refuses bigint = varchar, and `CONCAT(key)` on MySQL and MariaDB, which would otherwise compare as numbers and skip the taggables index (`CAST(... AS CHAR)` takes the connection's collation and fails when it differs from the table's).
- Tag keys of type `uuid` are version 7 UUIDs made by `Support\KeyGenerator`: `Str::orderedUuid()` needs a big-integer library on Laravel 6 and 7.
- A failed `Tag::save()` or `rename()` puts the model's attributes, original, changes and `exists` back as they were: the transaction undoes the database, and a later save must not write names that were rolled back.
- Events follow `Support\Transactions`, as in `laravel-likes`: after the outermost commit on the tags connection, dropped on rollback, and decided when the change is made (`Support\EventSwitch`).
- `phpstan.neon.dist` also analyses `tests/Fixtures`: PHPStan analyses a trait only through a class that uses it.
- `ConcurrencyTest` runs separate PHP processes against a shared database: a SQLite file by default, MySQL, MariaDB or PostgreSQL through the `TAGS_DB*` environment variables (the `databases` job of `.github/workflows/build.yml`). The worker exits 1 on any unexpected exception.
- From `7.x` the tests are Pest files. A test that changes the configuration before the database is migrated adds a trait from `tests/Concerns` with `uses()`; the tests that run inside RefreshDatabase's transaction are in `tests/RefreshDatabase`, under `tests/RefreshDatabaseTestCase.php`.
- From `10.x` on, the package ships Laravel Boost resources: `resources/boost/guidelines/core.blade.php` and `resources/boost/skills/tags-development/SKILL.md`, checked by `tests/Unit/BoostResourcesTest.php`, which also renders the guideline through Blade. Boost compiles the guideline with Blade, so every code snippet sits inside `@verbatim`. They describe only public API, stay the same on every line from `10.x` except the guideline's note on which Boost installs the skill, and change with the API. The lines below `10.x` have none, because Boost needs Laravel 10.

## Branch notes

Fixes land on the oldest affected line and are ported to every later line and `develop`.

## Documentation

https://pharaonic.dev/packages/laravel/tags

Keep this file factual and package-specific. General Pharaonic engineering policy belongs in the private engineering repository, not here.
