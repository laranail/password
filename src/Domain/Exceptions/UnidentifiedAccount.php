<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Domain\Exceptions;

use LogicException;

/**
 * A write for an account that has no identifier.
 *
 * Rows are keyed on the identifier, so writing without one would put every such account's
 * history and forced-change flag under the same empty key.
 */
final class UnidentifiedAccount extends LogicException implements PasswordException
{
    public static function missingIdentifier(): self
    {
        return new self(
            'The account has no usable identifier: getAuthIdentifier() must return a non-empty '
            . 'scalar or Stringable before anything can be stored for it.',
        );
    }
}
