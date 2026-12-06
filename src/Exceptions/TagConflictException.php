<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Exceptions;

use DomainException;

/**
 * A name (a tag's name, a translation of it, or an alias) already belongs to
 * another tag of the same type.
 */
final class TagConflictException extends DomainException
{
}
