<?php

declare(strict_types=1);

namespace Simtabi\Laranail\Password\Domain\ValueObjects;

/**
 * How the current password came to be.
 *
 * There is deliberately no `Imported` or `Unknown` case: the column is nullable, and
 * null already means "nobody recorded it" — which is what a legacy account, or one
 * backfilled by a migration, is. A third case with no writer would be an unused
 * extension point.
 */
enum PasswordOrigin: string
{
    /** The account holder chose it. */
    case Chosen = 'chosen';

    /** The system generated it: an invite, a reset, an administrator's temporary password. */
    case Generated = 'generated';

    /** Null-tolerant parse, for a column that may hold anything a previous version wrote. */
    public static function tryParse(mixed $value): ?self
    {
        return is_string($value) ? self::tryFrom($value) : null;
    }
}
