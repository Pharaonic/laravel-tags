## Basic Usage

Add `HasTags` to any model.

```php title="app/Models/Post.php"
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Pharaonic\Laravel\Tags\Concerns\HasTags;

class Post extends Model
{
    use HasTags;
}
```

### Attach, detach, sync and clear

Tags are given as names, `Tag` models, integer keys, or arrays and collections of these. Missing names are created (unless the policy says otherwise).

```php
use Pharaonic\Laravel\Tags\Models\Tag;

$post->attachTags(['Laravel', 'PHP']);   // Collection of the two tags
$post->attachTag('laravel');             // the same Laravel tag: it stays where it is
$post->attachTag(Tag::findOrCreate('Pest'));

$post->detachTag('php');                 // true: the post had it
$post->detachTags(['pest', 'unknown']);  // 1: how many the post lost

$result = $post->syncTags(['Laravel', 'Livewire']);
$result['attached']->pluck('name');      // ["Livewire"]
$result['detached'];                     // tags the post lost
$result['updated'];                      // tags whose metadata changed

$post->clearTags();                      // how many it lost
```

### Read tags

```php
$post->tags;                             // in the post's order, with pivot position and metadata
$post->hasTag('LARAVEL');                // true
$post->hasAnyTags(['vue', 'livewire']);  // true
$post->hasAllTags(['laravel', 'vue']);   // false

Post::with('tags')->get();               // eager loading
Post::withAnyTags(['laravel', 'php'])->get();
```

`hasTag()`, `hasAnyTags()` and `hasAllTags()` use the loaded `tags` relation when it is loaded, and query the database otherwise.

### Input rules

| Given | Means |
| --- | --- |
| `'php'`, `'2024'` | A name, always; never a key |
| `5` | The tag with the integer key 5 (integer tag keys only) |
| `Tag` model | That tag; the way to give tags with UUID or ULID keys |
| `null`, floats, arrays inside arrays, blank names | Refused with `InvalidArgumentException` |

A key or model that does not exist throws `ModelNotFoundException`, and nothing is attached.
