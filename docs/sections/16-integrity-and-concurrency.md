## Integrity and Concurrency

The database, not a read before the write, keeps the data consistent:

- `tag_names` has a unique index on type and normalized name, so a name, translation or alias belongs to one tag even when two requests create it at once. The loser of the race reuses the winner's tag.
- `taggables` has a unique index on the model and the tag, so a model has a tag once.
- Untyped tags store an empty string, not NULL, so the indexes cover them too.
- Each write locks the tagged model's row before it reads the model's tags, so positions are computed by one writer at a time. This needs the model's table on the tags connection; a model on another connection is not locked.
- A merge locks both tags, so attachments to the source wait and then land on the target.

### Retries

A write that opens its own transaction runs again after a lost race (a deadlock, a serialization failure, a lock timeout, MariaDB's error 1020, a busy SQLite database), up to 5 runs with a short random pause. Inside your transaction, it runs once in a savepoint and the error reaches you, since the database may have rolled back your transaction:

```php
use Illuminate\Support\Facades\DB;

DB::transaction(function () use ($post) {
    $post->syncTags(['laravel', 'php']);
    $post->update(['tagged_at' => now()]);
}, 3);                                          // let Laravel retry the whole transaction
```

These guarantees are checked by tests that run separate PHP processes at the same moment on MySQL, MariaDB, PostgreSQL and SQLite.
