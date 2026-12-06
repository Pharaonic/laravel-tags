<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Tests\Fixtures;

use Pharaonic\Laravel\Tags\Models\Tag;

/**
 * A custom tag model, as an application configures it.
 */
class CustomTag extends Tag
{
    public function label(): string
    {
        return '#'.$this->name;
    }
}
