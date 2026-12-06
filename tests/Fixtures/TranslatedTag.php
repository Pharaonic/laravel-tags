<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Tests\Fixtures;

use Pharaonic\Laravel\Tags\Models\Tag;
use Pharaonic\Laravel\Translatable\Translatable;

/**
 * A tag model whose name is translated with Laravel Translatable.
 */
class TranslatedTag extends Tag
{
    use Translatable;

    /**
     * @var array<int, string>
     */
    protected $translatables = ['name'];

    /**
     * @return string
     */
    public function getTranslatableModel()
    {
        return TranslatedTagTranslation::class;
    }

    /**
     * @return string
     */
    public function getTranslatableTable()
    {
        return 'translated_tag_translations';
    }

    /**
     * @return string
     */
    public function getTranslatableField()
    {
        return 'tag_id';
    }
}
