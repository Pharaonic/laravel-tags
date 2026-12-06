:::badges
- Laravel Package {color=blue}
- {release.label} {color=green}
- {package.license} License {color=purple}
:::

# Tags

Tags for any Eloquent model. Add the `HasTags` trait, then attach, detach and sync tags by name, by `Tag` model or by key. Names are normalized, so spelling and case never create a duplicate; types, aliases and translations decide which tag a name means; and the database keeps each name to one tag even when requests race.

:::features
### Typed Tags {icon="tag"}
The same name in two types is two tags; untyped tags work as well.

### Name Identity {icon="translate"}
Unicode normalization, case folding, aliases and translations resolve to one tag.

### Aliases and Merging {icon="switch"}
Add aliases, rename with the old name kept, and merge duplicates.

### Tag Policies {icon="shield-check"}
Attach existing tags only, globally or per model.

### Search and Related {icon="search"}
Search, suggest, rank popular tags and find related tags and models.

:::

:::info Quick Tip
A string is always a tag name and an integer always a tag key, so `attachTag('2024')` tags the model with the name "2024", never with the tag whose key is 2024.
:::
