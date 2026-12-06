## Aliases and Merging

### Aliases

An alias is another name of a tag. It resolves to the tag everywhere a name is accepted: attach, sync, `hasTag()`, the scopes, search and suggestions.

```php
$tag = Tag::findOrCreate('JavaScript');
$tag->addAlias('JS');                       // TagName
$tag->addAlias('ecmascript', 'en');         // an alias with a locale

$post->attachTag('js');                     // the JavaScript tag
Tag::findByName('ECMAScript');              // the JavaScript tag

$tag->aliases;                              // TagName models, by normalized name
$tag->removeAlias('js');                    // true
```

Adding an alias the tag already has changes nothing. An alias is scoped to the tag's type, and it can never be the name or alias of another tag there: that throws `TagConflictException`. Since an alias is a name and not a tag, aliases can never chain or loop.

### Merging

Merge a duplicate into the tag you keep. Its taggings move to the target in one transaction.

```php
$source = Tag::findByName('js');
$target = Tag::findByName('JavaScript');

$source->mergeInto($target);                // the target, refreshed
$source->mergeInto($target, true);          // keep the source's names as aliases
```

| What | Happens |
| --- | --- |
| Models with only the source | Their tagging moves to the target, keeping position and metadata |
| Models with both tags | The target's tagging stays as it is; the source's is dropped |
| Source aliases | Move to the target |
| Source name and translations | Become aliases with `true`, dropped otherwise |
| Source slug, metadata, position | Dropped with the source |

Both tags must have the same type, and differ; otherwise `InvalidArgumentException`. Only `TagsMerged` is dispatched.
