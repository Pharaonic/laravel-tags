<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Tests\Fixtures;

use Pharaonic\Laravel\Tags\Contracts\TagNormalizer;
use Pharaonic\Laravel\Tags\Support\TagNameNormalizer;

/**
 * Drops a leading "#", then normalizes as the package does.
 */
final class HashtagNormalizer implements TagNormalizer
{
    private TagNameNormalizer $default;

    public function __construct()
    {
        $this->default = new TagNameNormalizer;
    }

    public function display(string $name): string
    {
        return ltrim($this->default->display($name), '#');
    }

    public function normalize(string $name): string
    {
        return $this->default->normalize($this->display($name));
    }
}
