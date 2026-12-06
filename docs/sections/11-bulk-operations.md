## Bulk Operations

Tag many models in a few queries. Models can be of several classes.

```php
use Pharaonic\Laravel\Tags\Models\Tag;

Tag::bulkCreate(['Laravel', 'PHP', 'laravel']);         // 2 tags, in order, no duplicates

Tag::bulkAttach($posts, ['featured']);                  // taggings created
Tag::bulkDetach($posts, ['draft']);                     // taggings removed

$result = Tag::bulkSync($posts, ['news', 'laravel']);
$result['attached'];                                    // counts
$result['detached'];
$result['updated'];
$result['changes'][$post->getMorphClass()][$post->getKey()]; // attached, detached and updated collections
```

`changes` holds the models that changed, by morph type and then key, since models of two classes can share a key. `bulkAttach()` and `bulkSync()` accept a type and metadata like their single-model forms, and each model's `auto_create` applies.

:::warning Chunks
The models are written in chunks of 500 of one class, one transaction per chunk. When a chunk fails (a refused new name, a missing tag), nothing in that chunk is written, but earlier chunks stay written. Wrap the call in your own transaction for all-or-nothing.
:::
