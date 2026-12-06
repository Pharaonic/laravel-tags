<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

class TranslatedTagTranslation extends Model
{
    public $timestamps = false;

    protected $table = 'translated_tag_translations';

    /**
     * @var array<int, string>
     */
    protected $guarded = [];
}
