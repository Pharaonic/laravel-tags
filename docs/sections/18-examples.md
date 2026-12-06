## Examples

### 1. Tagging posts from a form

- ===Controller

  ```php title="app/Http/Controllers/PostController.php"
  namespace App\Http\Controllers;

  use App\Models\Post;
  use Illuminate\Http\Request;
  use Pharaonic\Laravel\Tags\Exceptions\TagPolicyException;

  class PostController extends Controller
  {
      public function update(Request $request, Post $post)
      {
          $request->validate(['tags' => 'array', 'tags.*' => 'string|max:50']);

          try {
              $post->syncTags($request->input('tags', []));
          } catch (TagPolicyException $exception) {
              return back()->withErrors(['tags' => $exception->getMessage()]);
          }

          return redirect()->route('posts.show', $post);
      }
  }
  ```

- ===Blade View

  ```blade title="resources/views/posts/show.blade.php"
  @foreach ($post->tags as $tag)
      <a href="{{ route('tags.show', $tag->slug) }}">#{{ $tag->name }}</a>
  @endforeach
  ```

### 2. Autocomplete endpoint

```php title="routes/web.php"
use Illuminate\Http\Request;
use Pharaonic\Laravel\Tags\Models\Tag;

Route::get('/tags/suggest', function (Request $request) {
    return Tag::suggest((string) $request->query('q', ''), 8)
        ->map(fn (Tag $tag) => ['name' => $tag->name, 'slug' => $tag->slug]);
});
```

`GET /tags/suggest?q=lar` answers `200` with JSON such as `[{"name":"Laravel","slug":"laravel"},{"name":"Larastan","slug":"larastan"}]`.

### 3. Faceted filters with typed tags

`withAllTags([])` keeps every model, but `withAnyTags([])` matches none, so add the level filter only when it is set:

```php title="app/Http/Controllers/CourseController.php"
use App\Models\Course;

$query = Course::query()->withAllTags($request->input('topics', []), 'topic');

if ($request->filled('levels')) {
    $query->withAnyTags($request->input('levels'), 'level');
}

$courses = $query->with('tags')->paginate();
```

### 4. Cleaning up duplicates

```php title="app/Console/Commands/MergeTags.php"
use Pharaonic\Laravel\Tags\Models\Tag;

$duplicates = ['js' => 'JavaScript', 'ts' => 'TypeScript'];

foreach ($duplicates as $from => $into) {
    $source = Tag::findByName($from);
    $target = Tag::findByName($into);

    if ($source && $target && ! $source->is($target)) {
        $source->mergeInto($target, true);   // "js" keeps working as an alias
    }
}
```

### 5. Related posts with a similarity score

```php title="app/Http/Controllers/PostController.php"
use Pharaonic\Laravel\Tags\Models\Tag;

$related = $post->relatedModels(Tag::ANY_TYPE, true)
    ->where('published', true)
    ->limit(4)
    ->get();

foreach ($related as $item) {
    $item->shared_tags_count;   // e.g. 3
    $item->similarity;          // e.g. 0.6
}
```
