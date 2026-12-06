# Changelog

All notable changes to this project are documented here.

## 13.0.0 - Unreleased

First release of the Laravel 13 line, built from 12.0.0.

### Compatibility

- Laravel 13.0+ on PHP 8.3, 8.4, 8.5 and 8.6. PHP 8.2 is no longer supported on this line.
- The same API and behavior as 12.0.0.
- Laravel Boost 2 installs the guideline and the `tags-development` skill.

## 12.0.0 - Unreleased

First release of the Laravel 12 line, built from 11.0.0.

### Compatibility

- Laravel 12.0+ on PHP 8.2, 8.3, 8.4 and 8.5.
- The same API and behavior as 11.0.0.
- Laravel Boost 2 (Laravel 12.41.1 and later) installs the guideline and the `tags-development` skill.

## 11.0.0 - Unreleased

First release of the Laravel 11 line, built from 10.0.0.

### Compatibility

- Laravel 11.0+ on PHP 8.2, 8.3 and 8.4. PHP 8.1 is no longer supported on this line.
- The same API and behavior as 10.0.0.
- Laravel Boost 2 (Laravel 11.45.3 and later) installs the guideline and the `tags-development` skill.

## 10.0.0 - Unreleased

First release of the Laravel 10 line, built from 9.0.0.

### Compatibility

- Laravel 10.0+ on PHP 8.1, 8.2 and 8.3. PHP 8.0 is no longer supported on this line.
- The same API and behavior as 9.0.0.

### Added

- Laravel Boost resources: a `resources/boost/guidelines/core.blade.php` guideline, installed by `php artisan boost:install` with Boost 1 on Laravel 10.49 and later, and a `tags-development` skill, a Boost 2 addition that Laravel 10 does not install. The docs have an AI Ready section.

## 9.0.0 - Unreleased

First release of the Laravel 9 line, built from 8.0.0.

### Compatibility

- Laravel 9.0+ on PHP 8.0, 8.1 and 8.2.
- The same API and behavior as 8.0.0.

## 8.0.0 - Unreleased

First release of the Laravel 8 line, built from 7.0.0.

### Compatibility

- Laravel 8.75+ on PHP 8.0 and 8.1.
- The same API and behavior as 7.0.0.

## 7.0.0 - Unreleased

First release of the Laravel 7 line, built from 6.0.0.

### Compatibility

- Laravel 7.30+ on PHP 8.0.
- The same API and behavior as 6.0.0.

## 6.0.0 - Unreleased

### Added

- First release of `pharaonic/laravel-tags`, the successor of `pharaonic/laravel-taggable`, for Laravel 6 on PHP 8.0.
- `HasTags` for any Eloquent model: attach, detach, sync and clear tags given as names, `Tag` models or integer keys; `hasTag()`, `hasAnyTags()`, `hasAllTags()`; the `withAnyTags`, `withAllTags`, `withoutTags`, `withoutAnyTags` and `withTagsCount` scopes.
- Typed and untyped tags, Unicode-aware name normalization, one tag per name and type enforced by a unique index, slugs from Laravel Sluggable, and translated names through Laravel Translatable.
- Aliases, renames that can keep the old name as an alias, and merging tags.
- `auto_create` policy: refuse unknown names instead of creating tags, globally or per model.
- Tagging metadata and per-model tag order; the global tag order.
- Search, suggestions, popular and unused tags, related tags, and related models with an optional similarity score.
- Bulk create, attach, detach and sync.
- Events dispatched after the transaction commits: `TagCreated`, `TagRenamed`, `TagDeleted`, `TagsMerged`, `TagAliasAdded`, `TagAliasRemoved`, `TagsAttached`, `TagsDetached` and `TagsSynced`.
- `tags:prune`, a dry run unless `--apply` is given.
- English and Arabic messages.
