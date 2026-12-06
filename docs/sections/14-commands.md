## Commands

`tags:prune` deletes taggings of models that no longer exist (left by mass deletes, which fire no model events) and tags no model has.

```bash title="Terminal" no-line-numbers
php artisan tags:prune                    # report both
php artisan tags:prune --orphans --apply  # delete orphaned taggings only
php artisan tags:prune --unused --apply   # delete unused tags only
php artisan tags:prune --apply            # both
```

Without `--apply` it only reports. It exits with 0, or 1 on an error.

Taggings of a type that is not a model class or morph alias, or whose table is on another connection, are skipped with a warning.
