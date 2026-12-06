## Querying

### Model scopes

Each scope takes names, models or keys and the type argument (every type when omitted).

```php
Post::withAnyTags(['laravel', 'php'])->get();      // at least one
Post::withAllTags(['laravel', 'php'])->get();      // every one
Post::withoutTags(['draft'])->get();               // none of them
Post::withoutAnyTags()->get();                     // no tag at all
Post::withoutAnyTags('topic')->get();              // no tag of the type
Post::withTagsCount()->get();                      // a tags_count column
Post::withAnyTags('laravel', 'framework')->get();  // in one type
```

An unknown name matches nothing: `withAnyTags(['unknown'])` finds no model, and `withAllTags(['laravel', 'unknown'])` finds none either. An empty list in `withAnyTags()` finds nothing.

### Tag scopes

```php
Tag::query()->ofType('topic')->get();      // null for untyped tags
Tag::query()->ordered()->get();
Tag::query()->popular()->limit(10)->get(); // with taggables_count, most used first
Tag::query()->unused()->get();             // tags no model has
```

### Tagged models of a tag

```php
$tag->models(Post::class)->latest()->paginate();
$tag->taggables()->count();
```
