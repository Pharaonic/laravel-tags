## Translations

Tag names can be translated with `pharaonic/laravel-translatable`. Every translation is a name of the tag, so a tag created in English is found by its Arabic name too.

```bash title="Terminal" no-line-numbers
composer require pharaonic/laravel-translatable
```

Make a tag model that translates `name` with the table strategy, and a model and table for its translations:

```php title="app/Models/Tag.php"
namespace App\Models;

use Pharaonic\Laravel\Tags\Models\Tag as BaseTag;
use Pharaonic\Laravel\Translatable\Translatable;

class Tag extends BaseTag
{
    use Translatable;

    protected $translatables = ['name'];

    public function getTranslatableModel()
    {
        return TagTranslation::class;
    }

    public function getTranslatableField()
    {
        return 'tag_id';
    }
}
```

```php title="app/Models/TagTranslation.php"
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TagTranslation extends Model
{
    public $timestamps = false;

    protected $guarded = [];
}
```

The translations table (`tag_translations` by Translatable's convention) has `tag_id`, `locale` and `name` columns. Then set the model in the configuration:

```php title="config/pharaonic/tags.php"
'models' => [
    'tag' => App\Models\Tag::class,
    // ...
],
```

### Using translated tags

```php
$tag = new App\Models\Tag;
$tag->setTranslation('name', 'en', 'Programming');
$tag->setTranslation('name', 'ar', 'برمجة');
$tag->save();

Tag::findByName('برمجة');                    // the same tag
app()->setLocale('ar');
$post->attachTag('تصميم');                   // a new tag, named in Arabic
```

The `tags.name` column keeps one canonical name (the current locale's when the tag is created). A translation cannot be another tag's name: saving it throws `TagConflictException`. Without Laravel Translatable installed, none of this is needed and the package never loads it.
