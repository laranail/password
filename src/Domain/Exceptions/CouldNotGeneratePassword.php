<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Domain\Exceptions;

use RuntimeException;

/**
 * The recipe is valid but no draw from it satisfied the strength floor in the attempts
 * allowed — `length(4)->atLeast(4)`, say.
 *
 * A `RuntimeException` rather than an `InvalidArgumentException` (audit PT-8): the
 * arguments were accepted, and what failed is the outcome of running them.
 */
final class CouldNotGeneratePassword extends RuntimeException implements PasswordException
{
    public static function afterAttempts(int $attempts, int $length, int $minimumScore): self
    {
        return new self(
            "No {$length}-character password from this recipe reached score {$minimumScore} "
            . "in {$attempts} attempts — lengthen it or lower the floor.",
        );
    }
}
