## Configuration

Every option lives under `pharaonic.tags`. Set them in the published `config/pharaonic/tags.php` before running the migration when they change the schema (tables, key types, connection).

| Key | Default | Description |
| --- | --- | --- |
| `connection` | `null` | The connection of the three tables; `null` is the default connection. The tagged models' tables must be in the same database, because the query scopes join `taggables` in the model's query. |
| `models.tag` | `Models\Tag::class` | The tag model; a subclass adds behaviour or Laravel Translatable. |
| `models.tag_name` | `Models\TagName::class` | The model of `tag_names`. |
| `models.taggable` | `Models\Taggable::class` | The pivot model of `taggables`. |
| `tables.tags` / `tables.tag_names` / `tables.taggables` | `tags` / `tag_names` / `taggables` | Table names. |
| `tag_key_type` | `integer` | Keys of tags: `integer`, `uuid` (time-ordered version 7) or `ulid`. |
| `key_type` | `integer` | Keys of tagged models: `integer`, `uuid`, `ulid`, or `string` to tag models with different key types in one table. |
| `events` | `true` | Dispatch the package events. |
| `normalizer` | `Support\TagNameNormalizer::class` | The class that turns a name into its identity (implements `Contracts\TagNormalizer`). |
| `slug` | `['on_update' => false]` | Laravel Sluggable options for the slug: `separator`, `on_update`, `max_length`, `ascii_only`, `ascii_lang`. |
| `policy.auto_create` | `true` | Create tags for unknown names, or refuse them. |
| `cleanup_on_soft_delete` | `false` | Detach the tags of a soft-deleted model. |
| `cleanup_on_force_delete` | `true` | Detach the tags of a deleted (or force-deleted) model. |

```php title="config/pharaonic/tags.php"
return [
    // ...
    'key_type' => 'string',

    'policy' => [
        'auto_create' => false,
    ],
];
```

:::warning Changing the normalizer
The normalized form of every name is stored. Changing the normalizer after tags exist does not rewrite those values, so names may stop matching their tags.
:::
