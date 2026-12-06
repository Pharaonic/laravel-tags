:::badges
- Laravel Package {color=blue}
- {release.label} {color=green}
- {package.license} License {color=purple}
- AI Ready {color=violet}
:::

# Tags

Tags for any Eloquent model. Add the `HasTags` trait, then attach, detach and sync tags by name, by `Tag` model or by key. Names are normalized, so spelling and case never create a duplicate; types, aliases and translations decide which tag a name means; and the database keeps each name to one tag even when requests race.

:::success AI Ready
Laravel Tags ships Laravel Boost resources: a guideline loaded in every session, which Boost 1 installs on Laravel 10, and a `tags-development` skill for Boost 2. Run `php artisan boost:install` and Claude Code, Cursor, Codex, Copilot or Gemini CLI write correct tagging code. See [AI Ready](#ai-ready).
:::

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

### AI Ready {icon="bot"}
Laravel Boost guideline and skill included, so php artisan boost:install teaches your coding agent the package.

:::

:::info Quick Tip
A string is always a tag name and an integer always a tag key, so `attachTag('2024')` tags the model with the name "2024", never with the tag whose key is 2024.
:::
