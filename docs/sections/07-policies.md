## Tag Policies

By default an unknown name creates a new tag. Set `pharaonic.tags.policy.auto_create` to `false` to attach existing tags only, or override it on one model with an `autoCreatesTags()` method:

```php title="app/Models/Article.php"
use Illuminate\Database\Eloquent\Model;
use Pharaonic\Laravel\Tags\Concerns\HasTags;

class Article extends Model
{
    use HasTags;

    public function autoCreatesTags(): bool
    {
        return false;
    }
}
```

A name without a tag then throws `TagPolicyException`, and nothing of the write is saved:

```php
use Pharaonic\Laravel\Tags\Exceptions\TagPolicyException;

try {
    $article->attachTags(['Laravel', 'Something new']);
} catch (TagPolicyException $exception) {
    $exception->getMessage();   // "The tags [Something new] do not exist, ..."
}
```

`Tag::findOrCreate()` and `Tag::bulkCreate()` follow the configured `auto_create`.

Limits, allowed types and name rules belong in your own validation, for example `'tags' => 'array|max:5'` and `'tags.*' => 'string|min:2|max:40'`.
