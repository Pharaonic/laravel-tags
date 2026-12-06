## API Reference

### HasTags

`$tags` is a name, `Tag` model, integer key, or an array or collection of these. `$type` defaults as described in [Types and Names](#types-and-names).

| Method | Description | Returns |
| --- | --- | --- |
| `tags()` | The model's tags in its order, with `pivot` `id`, `position`, `metadata` | `TagsMorphToMany` |
| `tagsOfType(?string $type)` | Loaded tags of a type (`null` for untyped) | `Collection` |
| `attachTag($tag, ?string $type = null, ?array $metadata = null)` | Attach one tag | `Tag` |
| `attachTags($tags, ?string $type = null, ?array $metadata = null)` | Attach tags after the others | `Collection` |
| `detachTag($tag, ?string $type = '*')` | Whether the model had it | `bool` |
| `detachTags($tags, ?string $type = '*')` | How many the model lost | `int` |
| `syncTags($tags, ?string $type = '*', ?array $metadata = null)` | Keep only these tags (in the type) | `array` of `attached`, `detached`, `updated` |
| `clearTags(?string $type = '*')` | Detach every tag (of the type) | `int` |
| `hasTag($tag, ?string $type = '*')` | Whether the model has it | `bool` |
| `hasAnyTags($tags, ?string $type = '*')` | At least one | `bool` |
| `hasAllTags($tags, ?string $type = '*')` | Every one (true for none) | `bool` |
| `reorderTags($tags)` | Put these first | `void` |
| `relatedModels(?string $type = '*', bool $similarity = false)` | Models sharing tags | `Builder` |
| `autoCreatesTags()` | Whether unknown names create tags; override per model | `bool` |
| `scopeWithAnyTags($tags, $type)`, `scopeWithAllTags`, `scopeWithoutTags` | Filter models | — |
| `scopeWithoutAnyTags(?string $type = '*')` | Models without tags | — |
| `scopeWithTagsCount(?string $type = '*')` | Add `tags_count` | — |

### Tag

| Method | Description | Returns |
| --- | --- | --- |
| `Tag::findByName(string $name, ?string $type = null)` | Through names, translations and aliases | `?Tag` |
| `Tag::findOrCreate(string $name, ?string $type = null)` | Find or create under the global policy | `Tag` |
| `Tag::bulkCreate($names, ?string $type = null)` | Find or create many | `Collection` |
| `Tag::bulkAttach($models, $tags, ?string $type = null, ?array $metadata = null)` | Taggings created | `int` |
| `Tag::bulkDetach($models, $tags, ?string $type = '*')` | Taggings removed | `int` |
| `Tag::bulkSync($models, $tags, ?string $type = '*', ?array $metadata = null)` | Counts, and `changes` by morph type and key | `array` |
| `Tag::suggest(string $term, int $limit = 10, ?string $type = '*', ?string $locale = null)` | Prefix suggestions | `Collection` |
| `Tag::reorder($tags)` | Global positions 1, 2, … | `void` |
| `Tag::withoutTagEvents(callable $callback)` | Run without package events | callback result |
| `rename(string $name, bool $keepOldNameAsAlias = false)` | Rename | `Tag` |
| `addAlias(string $alias, ?string $locale = null)` | Add an alias | `TagName` |
| `removeAlias(string $alias)` | Whether it had it | `bool` |
| `mergeInto(Tag $target, bool $keepNameAsAlias = false)` | Merge and delete this tag | `Tag` (the target) |
| `deleteIfUnused()` | Delete when no model has it | `bool` |
| `related(?string $modelClass = null)` | Co-occurring tags with `cooccurrences` | `Builder` |
| `models(string $class)` | Tagged models of a class | `TagsMorphToMany` |
| `names()`, `aliases()`, `taggables()` | Relations | `HasMany` |
| `scopeOfType`, `scopeOrdered`, `scopeSearch`, `scopePopular`, `scopeUnused` | Query scopes | — |

| Property | Description |
| --- | --- |
| `name` | The canonical name |
| `slug` | The slug |
| `type` | The type, or `null` |
| `position` | The global position |
| `metadata` | An array, or `null` |
| `Tag::ANY_TYPE` | `'*'`: every type |

### Exceptions

| Exception | Thrown when |
| --- | --- |
| `TagConflictException` | A name, alias or translation belongs to another tag |
| `TagPolicyException` | A name has no tag and `auto_create` is off |
| `RetryableWriteException` | A concurrent write changed what a write read; the package runs it again unless it ran inside your transaction |
| `InvalidArgumentException` | Invalid names, types, keys, metadata or input values |
| `ModelNotFoundException` | A given key or tag does not exist or is not visible |

All package exceptions are in `Pharaonic\Laravel\Tags\Exceptions`.
