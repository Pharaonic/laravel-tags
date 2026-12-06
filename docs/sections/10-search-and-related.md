## Search and Related

### Search

`search` matches tags whose name, translation, alias or slug contains the term, exact names first, then names that start with it, then by name.

```php
Tag::query()->search('lara')->get();
Tag::query()->search('lara', 'topic')->get();          // in one type
Tag::query()->search('برم', Tag::ANY_TYPE, 'ar')->get(); // names in one locale, plus aliases
```

The term is normalized like a name, and `%` and `_` in it are literal characters.

### Suggestions

`Tag::suggest()` returns tags with a name, translation or alias that starts with the term: exact names first, then the most used, then by name.

```php
Tag::suggest('lar');                         // up to 10
Tag::suggest('lar', 5, 'topic', 'en');       // limit, type, locale
```

### Related tags

Tags that share models with a tag, with a `cooccurrences` column, the most shared first.

```php
$tag->related()->limit(10)->get();
$tag->related(Post::class)->get();           // through posts only
```

### Related models

Models of the same class that share tags with a model, with a `shared_tags_count` column. With `true`, a `similarity` column (the Jaccard index: shared tags divided by the tags either model has) orders them first.

```php
$post->relatedModels()->limit(5)->get();
$post->relatedModels('topic')->get();                    // through topic tags only
$post->relatedModels(Tag::ANY_TYPE, true)->limit(5)->get();
```

Both return query builders, so you can add constraints, eager loads and pagination.
