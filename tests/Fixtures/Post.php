<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Pharaonic\Laravel\Tags\Concerns\HasTags;

class Post extends Model
{
    use HasTags;

    /**
     * @var array<int, string>
     */
    protected $guarded = [];
}
