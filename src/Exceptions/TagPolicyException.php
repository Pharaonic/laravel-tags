<?php

declare(strict_types=1);

namespace Pharaonic\Laravel\Tags\Exceptions;

use DomainException;

/**
 * A name has no tag and auto_create is off. Nothing of the write was saved.
 */
final class TagPolicyException extends DomainException
{
}
