<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Domain\Exceptions;

use InvalidArgumentException;

/**
 * An empty value offered where an already-hashed password belongs.
 *
 * Its message never names the value: the whole reason the empty case is rejected at the
 * boundary is that what reaches a hash parameter is the kind of thing that must not be
 * echoed back.
 */
final class InvalidHashedPassword extends InvalidArgumentException implements PasswordException
{
    public static function empty(): self
    {
        return new self('A hashed password cannot be empty.');
    }
}
