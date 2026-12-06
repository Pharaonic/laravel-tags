<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Pharaonic\Laravel\Tags\Concerns\HasTags;

class SoftPost extends Model
{
    use HasTags;
    use SoftDeletes;

    /**
     * @var array<int, string>
     */
    protected $guarded = [];
}
