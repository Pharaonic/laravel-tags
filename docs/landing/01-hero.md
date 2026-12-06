---
view: components.packages.package-hero
badges:
  - label: Laravel Package
    color: blue
  - label: "{package.latestVersionLabel}"
    color: green
  - label: "{package.license} License"
    color: purple
  - label: "{package.downloadsShort}+ downloads"
    color: blue
  - label: AI Ready · Laravel Boost
    color: violet
eyebrow: "{package.name}"
title: One tag per name,
highlight: whatever the spelling
buttons:
  - label: View Full Documentation
    href: "{card.docsUrl}"
    style: primary
    icon: arrow-right
  - label: View on GitHub
    href: "{package.githubUrl}"
    style: ghost
    external: true
install: "{card.install}"
labels:
  copy: Copy
  copied: Copied!
---

{package.name} tags any Eloquent model with typed tags whose names are normalized, aliased and translated, so "Laravel", " LARAVEL " and an alias like "L5" all land on the same tag. The database keeps each name to one tag, even when requests race. It is AI ready: `php artisan boost:install` teaches your coding agent the whole package through Laravel Boost.
