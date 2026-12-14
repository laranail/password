<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Domain\Exceptions;

use InvalidArgumentException;

/**
 * A keep-N outside the representable range.
 *
 * This exists because the number arrived from somewhere a typo survives — a `--keep`
 * option, a config value, a published file. A negative keep used to reach the pruner,
 * where it produced an empty keep-set and deleted every archived hash for every user
 * (audit PH-3); the ceiling exists because each remembered hash costs one verification
 * at the application's own hashing cost, on a route that need not be authenticated
 * (audit PH-7).
 */
final class InvalidKeep extends InvalidArgumentException implements PasswordException
{
    public static function outOfRange(int $given, int $max): self
    {
        return new self("A keep-N must be between 0 and {$max}; {$given} given.");
    }

    public static function notNumeric(string $given): self
    {
        return new self("A keep-N must be a whole number; '{$given}' given.");
    }
}
