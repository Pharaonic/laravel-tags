## Installation

Install the package with Composer and run the migrations.

### Requirements

- PHP 8.2, 8.3, 8.4 or 8.5
- Laravel 12.x
- `pharaonic/laravel-sluggable` (installed with the package) for tag slugs
- Optional: `pharaonic/laravel-translatable` to translate tag names

### Composer Installation

```bash title="Terminal" no-line-numbers
composer require pharaonic/laravel-tags
```

The service provider is registered automatically.

### Run Migrations

```bash title="Terminal" no-line-numbers
php artisan migrate
```

The migrations create three tables:

| Table | Holds |
| --- | --- |
| `tags` | One row per tag: name, slug, type, position and metadata |
| `tag_names` | Every name a tag answers to: its name, its translations and its aliases, with a unique index on type and normalized name |
| `taggables` | One row per tagged model, with the tagging's position and metadata |

:::warning Existing tables
Each migration refuses to run when its table exists. `pharaonic/laravel-taggable` and `spatie/laravel-tags` both use `tags` and `taggables`: rename or drop them first (see the [Upgrade Guide](#upgrade-guide)), or set other table names in the configuration.
:::

### Publish Files

Publish only what you need to change:

```bash title="Terminal" no-line-numbers
php artisan vendor:publish --tag=tags-config
php artisan vendor:publish --tag=tags-migrations
php artisan vendor:publish --tag=tags-translations
```

The configuration is published to `config/pharaonic/tags.php`. The `laravel-tags` tag publishes all three.

:::success Installation Complete
Add `HasTags` to a model and start tagging.
:::
