<p align="center"><a href="https://pharaonic.dev/packages/laravel/tags" target="_blank"><img src="https://raw.githubusercontent.com/Pharaonic/laravel-tags/develop/docs/cover.webp"></a></p>

<p align="center">
  <a href="https://php.net" target="_blank"><img src="https://img.shields.io/static/v1?label=PHP&message=8.2%20|%208.3%20|%208.4%20|%208.5&color=blue&style=flat-square" alt="PHP Version : 8.2 | 8.3 | 8.4 | 8.5"></a>
  <a href="https://laravel.com" target="_blank"><img src="https://img.shields.io/static/v1?label=Laravel&message=12.x&color=F05340&style=flat-square" alt="Laravel Version : 12.x"></a>
  <img src="https://img.shields.io/static/v1?label=License&message=MIT&color=brightgreen&style=flat-square" alt="License">
  <img src="https://github.com/Pharaonic/laravel-tags/actions/workflows/build.yml/badge.svg?branch=12.x" alt="Build">
  <br>
  <a href="https://packagist.org/packages/Pharaonic/laravel-tags" target="_blank"><img src="https://img.shields.io/static/v1?label=Packagist&message=pharaonic/laravel-tags&color=blue&logo=packagist&logoColor=white" alt="Source"></a>
  <a href="https://packagist.org/packages/pharaonic/laravel-tags" target="_blank"><img src="https://poser.pugx.org/pharaonic/laravel-tags/v" alt="Packagist Version"></a>
  <a href="https://packagist.org/packages/pharaonic/laravel-tags" target="_blank"><img src="https://poser.pugx.org/pharaonic/laravel-tags/downloads" alt="Packagist Downloads"></a>
  <a href="https://pharaonic.dev/packages/laravel/tags#ai-ready" target="_blank"><img src="https://img.shields.io/static/v1?label=AI%20Ready&message=Laravel%20Boost&color=8B5CF6&style=flat-square" alt="AI Ready: Laravel Boost"></a>
</p>

<h3 align="center">Tags for Eloquent models: typed, normalized and aliased, with one identity per name kept by the database.</h3>
<br>

## Installation

```bash
composer require pharaonic/laravel-tags
php artisan migrate
```

The service provider is registered automatically, and `migrate` creates the `tags`, `tag_names` and `taggables` tables. Publish the configuration to rename the tables, change the key types, or turn off automatic tag creation:

```bash
php artisan vendor:publish --tag=tags-config
```

## Usage

```php
use Illuminate\Database\Eloquent\Model;
use Pharaonic\Laravel\Tags\Concerns\HasTags;

class Post extends Model
{
    use HasTags;
}
```

```php
$post->attachTags(['Laravel', 'PHP']);       // created when missing
$post->attachTag('php');                     // the same tag: names are normalized
$post->attachTag('Laravel', 'framework');    // another tag: a type of its own
$post->syncTags(['laravel', 'Pest']);        // ['attached' => ..., 'detached' => ..., 'updated' => ...]
$post->hasTag('LARAVEL');                    // true

Tag::findOrCreate('JavaScript')->addAlias('JS');
$post->attachTag('js');                      // the JavaScript tag

Post::withAllTags(['laravel', 'pest'])->get();
Tag::suggest('lar');                         // Laravel, Larastan, ...
$post->relatedModels(Tag::ANY_TYPE, true)->limit(5)->get();
```

## Documentation

Full documentation: [Laravel Tags Documentation](https://pharaonic.dev/packages/laravel/tags).

## Support & Security

See [SUPPORT.md](SUPPORT.md) and [SECURITY.md](SECURITY.md). Contributions are welcome; see [CONTRIBUTING.md](CONTRIBUTING.md).

## License

MIT. See [LICENSE](LICENSE).
