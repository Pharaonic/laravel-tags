## Laravel Tags (pharaonic/laravel-tags)

Polymorphic tags for Eloquent models: typed and untyped tags, normalized names, aliases, merging, search and bulk operations, with each name and type kept to one tag by a database index. The `tags-development` skill holds the full API, events and testing; it is a Boost 2 addition, and Boost 1, the release for Laravel 10, installs this guideline only.

### Conventions

- `Pharaonic\Laravel\Tags\Concerns\HasTags` goes on any model that is tagged. Tags are given as names, `Tag` models or integer keys, alone or in an array or collection.
- Names are normalized: `'Laravel'`, `' LARAVEL '` and an alias such as `'L5'` are one tag. Find tags with `Tag::findByName()`, never with `where('name', ...)`.
- A tag has a type or none (`null`), and the same name in two types is two tags. Writes default to untyped; `detachTag(s)()`, `syncTags()`, `clearTags()`, `hasTag()` and the scopes default to every type (`Tag::ANY_TYPE`), and `null` there means untyped only.
- Writes return results instead of the model: `attachTags()` the tags, `detachTags()` a count, `syncTags()` the `attached`, `detached` and `updated` tags.
- Unknown names create tags unless `pharaonic.tags.policy.auto_create` is false or the model's `autoCreatesTags()` returns false; then `TagPolicyException` is thrown and nothing is written. A name that belongs to another tag throws `TagConflictException`.
- Filter and count in SQL with the scopes (`withAnyTags`, `withAllTags`, `withoutTags`, `withTagsCount`) and eager load with `with('tags')`.
- Events are dispatched after the outermost transaction commits and dropped on rollback. Turn them off with `pharaonic.tags.events` or `Tag::withoutTagEvents(fn () => ...)`.

### Main features

@verbatim
<code-snippet name="Tag a model" lang="php">
use Pharaonic\Laravel\Tags\Concerns\HasTags;
use Pharaonic\Laravel\Tags\Models\Tag;

class Post extends Model { use HasTags; }

$post->attachTags(['Laravel', 'PHP']);     // created when missing
$post->attachTag('php');                   // the same PHP tag
$post->attachTag('Laravel', 'framework');  // another tag, of the type "framework"
$post->syncTags(['laravel', 'Pest']);      // ['attached' => ..., 'detached' => ..., 'updated' => ...]
$post->hasTag('LARAVEL');                  // true

Tag::findOrCreate('JavaScript')->addAlias('JS');
$post->attachTag('js');                    // the JavaScript tag
</code-snippet>
@endverbatim

@verbatim
<code-snippet name="Query by tags" lang="php">
use Pharaonic\Laravel\Tags\Models\Tag;

Post::withAllTags(['laravel', 'pest'])->with('tags')->paginate();
Post::withAnyTags(['beginner'], 'level')->withTagsCount()->get();

Tag::suggest((string) $request->query('q', ''), 8);
$post->relatedModels(Tag::ANY_TYPE, true)->limit(4)->get(); // shared_tags_count, similarity
</code-snippet>
@endverbatim
