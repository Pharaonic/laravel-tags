<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Contracts;

/**
 * Turns tag names into what a tag shows and into the identity that decides
 * which names are one tag. Bind your own through pharaonic.tags.normalizer.
 */
interface TagNormalizer
{
    /**
     * The form a tag shows: the name, cleaned but keeping its case.
     * An empty string when nothing is left.
     */
    public function display(string $name): string;

    /**
     * The identity of the name: two names with the same identity are one tag
     * (within one type). An empty string when nothing is left.
     */
    public function normalize(string $name): string;
}
