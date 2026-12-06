<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Tests\Fixtures;

/**
 * A model that only takes existing tags.
 */
class PolicyPost extends Post
{
    protected $table = 'posts';

    public function autoCreatesTags(): bool
    {
        return false;
    }
}
