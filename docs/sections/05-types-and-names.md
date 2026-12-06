## Types and Names

### Types

A tag has a type, or none. The same name in two types is two tags.

```php
$post->attachTag('Laravel');               // untyped
$post->attachTag('Laravel', 'framework');  // another tag, of the type "framework"

$post->tagsOfType('framework');            // from the loaded relation
$post->tagsOfType(null);                   // the untyped tags
```

The type argument works the same way everywhere:

| Method | Type omitted | `null` | `'topic'` |
| --- | --- | --- | --- |
| `attachTag()`, `attachTags()`, `findOrCreate()` | untyped | untyped | the type |
| `detachTag(s)()`, `syncTags()`, `clearTags()`, `hasTag()` and the scopes | every type (`Tag::ANY_TYPE`) | untyped only | the type |

A type is a non-empty string of up to 64 characters without surrounding spaces, never `'*'` (that is `Tag::ANY_TYPE`). The type of a saved tag cannot change.

### Name identity

Two names are the same tag when their normalized forms match. The default normalizer:

1. Applies Unicode NFC, turns control and invisible format characters (such as zero-width spaces) into spaces, collapses whitespace and trims: this is the name that is stored and shown.
2. Applies NFKC, full Unicode case folding and NFKC again for the identity.

```php
$tag = Tag::findOrCreate('  Café   Society ');
$tag->name;                                 // "Café Society"

Tag::findByName('CAFÉ SOCIETY');            // the same tag
Tag::findOrCreate('Straße');
Tag::findByName('STRASSE');                 // the Straße tag: full case folding
```

A name has at least one visible character and up to 255 characters. When the same name appears twice in one call, the first spelling is the one a new tag gets.

### Custom normalizer

Implement `Contracts\TagNormalizer` and set `pharaonic.tags.normalizer`.

```php title="app/Tags/HashtagNormalizer.php"
namespace App\Tags;

use Pharaonic\Laravel\Tags\Contracts\TagNormalizer;
use Pharaonic\Laravel\Tags\Support\TagNameNormalizer;

class HashtagNormalizer implements TagNormalizer
{
    public function display(string $name): string
    {
        return ltrim((new TagNameNormalizer)->display($name), '#');
    }

    public function normalize(string $name): string
    {
        return (new TagNameNormalizer)->normalize($this->display($name));
    }
}
```

### Slugs

Slugs come from Laravel Sluggable and are unique across all types: the same name in two types gets `laravel` and `laravel-2`. They do not change on rename unless `pharaonic.tags.slug.on_update` is `true`.

### Rename

```php
$tag->rename('Laravel Framework');          // the old name is forgotten
$tag->rename('Laravel', true);              // the old name stays as an alias
```

Renaming to a name another tag of the type has throws `TagConflictException`.
