---
name: Tags

action:
  label: View on Packagist
  href: "{package.packagistUrl}"

views: components.packages

breadcrumbs:
  - label: Home
    href: route:home
  - label: Packages
    href: route:packages.index
  - label: "{technology.name} Packages"
    href: "url:/packages/{technology.slug}"
  - label: "{package.name}"

card:
  topic: database
  icon: tag
  tags: tags tagging taggable eloquent polymorphic types aliases merge normalization unicode slugs translations policies search suggestions related bulk spatie ai-ready laravel-boost
  description: "Tag any Eloquent model with typed, normalized tags: one tag per name kept by a unique index, aliases and merges, tag policies, translations, search, suggestions and related models."

seo:
  title: "{package.fullName} - Typed, Normalized Tags for Eloquent Models"
  description: "{package.name} adds tags to Laravel Eloquent models: typed and untyped tags, Unicode-aware name identity, aliases, merging, policies, search, suggestions and related models. {package.downloadsShort}+ downloads, {package.license} licensed."
  keywords: laravel tags, laravel tagging, eloquent tags, laravel taggable, laravel tag types, laravel tag aliases, laravel tag merge, laravel tag suggestions, laravel related posts, spatie laravel-tags alternative, laravel boost, ai ready
  author: Pharaonic
  images:
    - "{package.cover}"
  openGraph:
    type: website
    siteName: Pharaonic
  twitter:
    card: summary_large_image

schema:
  "@type": SoftwareSourceCode
  name: "{package.name}"
  description: "{package.name} is a Laravel package that tags Eloquent models with typed, normalized and aliased tags."
  image: "{package.cover}"
  codeRepository: "{package.githubUrl}"
  programmingLanguage: "{package.language}"
  runtimePlatform: "{technology.name}"
  version: "{package.version}"
  datePublished: "{package.publishedAt}"
  dateModified: "{package.updatedAt}"
  license: "https://opensource.org/licenses/{package.license}"
  isAccessibleForFree: true
  sameAs:
    - "{package.githubUrl}"
    - "{package.packagistUrl}"
  author:
    "@id": url:/#organization
  publisher:
    "@id": url:/#organization
  interactionStatistic:
    "@type": InteractionCounter
    interactionType: https://schema.org/DownloadAction
    userInteractionCount: "{package.downloads}"
---
