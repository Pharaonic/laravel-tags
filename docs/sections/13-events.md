## Events

Every event is dispatched after the outermost database transaction commits, and dropped when it rolls back. Outside a transaction it is dispatched right after the write.

| Event | Properties | Dispatched when |
| --- | --- | --- |
| `TagCreated` | `$tag` | A tag is created |
| `TagRenamed` | `$tag`, `$previousName` | A tag's name changes |
| `TagDeleted` | `$tag` | A tag is deleted |
| `TagsMerged` | `$source`, `$target`, `$movedTaggings`, `$keptNameAsAlias` | A tag is merged into another |
| `TagAliasAdded` | `$tag`, `$alias` (`TagName`) | An alias is added (not when it existed) |
| `TagAliasRemoved` | `$tag`, `$alias` | An alias is removed |
| `TagsAttached` | `$model`, `$tags` | A model gained tags |
| `TagsDetached` | `$model`, `$tags` | A model lost tags |
| `TagsSynced` | `$model`, `$attached`, `$detached`, `$updated` | A sync changed a model's tags |

All events are in the `Pharaonic\Laravel\Tags\Events` namespace.

```php title="app/Providers/EventServiceProvider.php"
use App\Listeners\RefreshTagCloud;
use Pharaonic\Laravel\Tags\Events\TagsAttached;
use Pharaonic\Laravel\Tags\Events\TagsDetached;

protected $listen = [
    TagsAttached::class => [RefreshTagCloud::class],
    TagsDetached::class => [RefreshTagCloud::class],
];
```

### Turning events off

```php
Tag::withoutTagEvents(function () use ($posts) {
    Tag::bulkAttach($posts, ['imported']);
});
```

Set `pharaonic.tags.events` to `false` to dispatch none. A change made inside `withoutTagEvents()` stays silent even when its transaction commits after the callback returned.

:::tip Testing
`Event::fake()` does not stop a tag's names from being written: the package keeps them in `Tag::save()`, not in model event listeners. In tests that use `RefreshDatabase`, the events are dispatched as if its transaction were not there.
:::
